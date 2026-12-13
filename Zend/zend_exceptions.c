/*
   +----------------------------------------------------------------------+
   | Zend Engine                                                          |
   +----------------------------------------------------------------------+
   | Copyright © Zend Technologies Ltd., a subsidiary company of          |
   |     Perforce Software, Inc., and Contributors.                       |
   +----------------------------------------------------------------------+
   | This source file is subject to the Modified BSD License that is      |
   | bundled with this package in the file LICENSE, and is available      |
   | through the World Wide Web at <https://www.php.net/license/>.        |
   |                                                                      |
   | SPDX-License-Identifier: BSD-3-Clause                                |
   +----------------------------------------------------------------------+
   | Authors: Andi Gutmans <andi@php.net>                                 |
   |          Marcus Boerger <helly@php.net>                              |
   |          Sterling Hughes <sterling@php.net>                          |
   |          Zeev Suraski <zeev@php.net>                                 |
   +----------------------------------------------------------------------+
*/

#include "zend.h"
#include "zend_API.h"
#include "zend_builtin_functions.h"
#include "zend_interfaces.h"
#include "zend_exceptions.h"
#include "zend_vm.h"
#include "zend_dtrace.h"
#include "zend_smart_str.h"
#include "zend_exceptions_arginfo.h"
#include "zend_observer.h"
#include "zend_extensions.h"
#include "zend_enum.h"

#define ZEND_EXCEPTION_MESSAGE_OFF 0
#define ZEND_EXCEPTION_CODE_OFF 2
#define ZEND_EXCEPTION_FILE_OFF 3
#define ZEND_EXCEPTION_LINE_OFF 4
#define ZEND_EXCEPTION_TRACE_OFF 5
#define ZEND_EXCEPTION_PREVIOUS_OFF 6
#define ZEND_EXCEPTION_SIGNAL_ORIGIN_OFF 7

ZEND_API zend_class_entry *zend_ce_throwable;
ZEND_API zend_class_entry *zend_ce_exception;
ZEND_API zend_class_entry *zend_ce_error_exception;
ZEND_API zend_class_entry *zend_ce_error;
ZEND_API zend_class_entry *zend_ce_compile_error;
ZEND_API zend_class_entry *zend_ce_parse_error;
ZEND_API zend_class_entry *zend_ce_type_error;
ZEND_API zend_class_entry *zend_ce_argument_count_error;
ZEND_API zend_class_entry *zend_ce_value_error;
ZEND_API zend_class_entry *zend_ce_arithmetic_error;
ZEND_API zend_class_entry *zend_ce_division_by_zero_error;
ZEND_API zend_class_entry *zend_ce_unhandled_match_error;
ZEND_API zend_class_entry *zend_ce_request_parse_body_exception;
ZEND_API zend_class_entry *zend_ce_signal_origin;
ZEND_API zend_class_entry *zend_ce_structured_exception;

/* Internal pseudo-exception that is not exposed to userland. Throwing this exception *does not* execute finally blocks. */
static zend_class_entry zend_ce_unwind_exit;

/* Internal pseudo-exception that is not exposed to userland. Throwing this exception *does* execute finally blocks. */
static zend_class_entry zend_ce_graceful_exit;

/* Internal pseudo-exception for inline try's bubble: unwinds the current frame, then returns its value. */
static zend_class_entry zend_ce_try_return;
static zend_object_handlers try_return_handlers;

typedef struct {
	zval value;
	const zend_execute_data *frame;
	zend_object std;
} zend_try_return;

ZEND_API void (*zend_throw_exception_hook)(zend_object *ex);

static zend_object_handlers default_exception_handlers;
ZEND_API zend_object_handlers zend_signal_exception_handlers;
static zend_object_handlers structured_exception_handlers;
ZEND_API zend_object_handlers zend_structured_signal_handlers;
ZEND_API zend_object_handlers zend_structured_case_handlers;

ZEND_TLS bool creating_signal;

/* Recursion guard: exceptions being rendered and values being formatted.
 * A bounded array, not C stack nodes, so a bailout can't leave it dangling; reset per request. */
#define STRUCTURED_ACTIVE_MAX 64
ZEND_TLS const void *structured_active[STRUCTURED_ACTIVE_MAX];
ZEND_TLS uint32_t structured_active_count;

void zend_structured_exceptions_reset(void)
{
	structured_active_count = 0;
}

/* Past the bound, everything counts as recursive. */
static bool structured_is_active(const void *value)
{
	if (structured_active_count == STRUCTURED_ACTIVE_MAX) {
		return true;
	}
	for (uint32_t i = 0; i < structured_active_count; i++) {
		if (structured_active[i] == value) {
			return true;
		}
	}
	return false;
}

static void structured_enter(const void *value)
{
	ZEND_ASSERT(structured_active_count < STRUCTURED_ACTIVE_MAX);
	structured_active[structured_active_count++] = value;
}

static void structured_leave(const void *value)
{
	ZEND_ASSERT(structured_active_count && structured_active[structured_active_count - 1] == value);
	structured_active_count--;
}

/* {{{ zend_implement_throwable */
static void zend_implement_throwable(zend_class_entry *interface, zend_class_entry *class_type)
{
	/* zend_ce_exception and zend_ce_error may not be initialized yet when this is called (e.g when
	 * implementing Throwable for Exception itself). Perform a manual inheritance check. */
	const zend_class_entry *root = class_type;
	while (root->parent) {
		root = root->parent;
	}
	if (zend_string_equals_literal(root->name, "Exception")
			|| zend_string_equals_literal(root->name, "Error")) {
		return;
	}

	bool can_extend = (class_type->ce_flags & ZEND_ACC_ENUM) == 0;

	zend_error_noreturn(E_ERROR,
		can_extend
			? "%s %pS cannot implement interface %pS, extend Exception or Error instead"
			: "%s %pS cannot implement interface %pS",
		zend_get_object_type_uc(class_type),
		class_type->name,
		interface->name);
}
/* }}} */

static inline zend_class_entry *i_get_exception_base(const zend_object *object) /* {{{ */
{
	return instanceof_function(object->ce, zend_ce_exception) ? zend_ce_exception : zend_ce_error;
}
/* }}} */

ZEND_API zend_class_entry *zend_get_exception_base(const zend_object *object) /* {{{ */
{
	return i_get_exception_base(object);
}
/* }}} */

void zend_exception_set_previous(zend_object *exception, zend_object *add_previous) /* {{{ */
{
	zval *previous, *ancestor, *ex;
	zval  pv, zv, rv;
	zend_class_entry *base_ce;

	if (!exception || !add_previous) {
		return;
	}

	if (exception == add_previous
	 || zend_is_unwind_exit(exception) || zend_is_graceful_exit(exception)
	 || zend_is_unwind_exit(add_previous) || zend_is_graceful_exit(add_previous)
	 || zend_is_try_return(exception) || zend_is_try_return(add_previous)) {
		OBJ_RELEASE(add_previous);
		return;
	}

	ZEND_ASSERT(instanceof_function(add_previous->ce, zend_ce_throwable)
		&& "Previous exception must implement Throwable");

	ZVAL_OBJ(&pv, add_previous);
	ZVAL_OBJ(&zv, exception);
	ex = &zv;
	do {
		ancestor = zend_read_property_ex(i_get_exception_base(add_previous), add_previous, ZSTR_KNOWN(ZEND_STR_PREVIOUS), 1, &rv);
		ZVAL_DEREF(ancestor);
		while (Z_TYPE_P(ancestor) == IS_OBJECT) {
			if (Z_OBJ_P(ancestor) == Z_OBJ_P(ex)) {
				OBJ_RELEASE(add_previous);
				return;
			}
			ancestor = zend_read_property_ex(i_get_exception_base(Z_OBJ_P(ancestor)), Z_OBJ_P(ancestor), ZSTR_KNOWN(ZEND_STR_PREVIOUS), 1, &rv);
			ZVAL_DEREF(ancestor);
		}
		base_ce = i_get_exception_base(Z_OBJ_P(ex));
		previous = zend_read_property_ex(base_ce, Z_OBJ_P(ex), ZSTR_KNOWN(ZEND_STR_PREVIOUS), 1, &rv);
		ZVAL_DEREF(previous);
		if (Z_TYPE_P(previous) == IS_NULL) {
			zend_update_property_ex(base_ce, Z_OBJ_P(ex), ZSTR_KNOWN(ZEND_STR_PREVIOUS), &pv);
			GC_DELREF(add_previous);
			return;
		}
		ex = previous;
	} while (Z_OBJ_P(ex) != add_previous);

	OBJ_RELEASE(add_previous);
}
/* }}} */

static zend_always_inline bool is_handle_exception_set(void) {
	zend_execute_data *execute_data = EG(current_execute_data);
	return !execute_data
		|| !execute_data->func
		|| !ZEND_USER_CODE(execute_data->func->common.type)
		|| execute_data->opline->opcode == ZEND_HANDLE_EXCEPTION;
}

static void zend_update_property_num_checked(zend_class_entry *scope, zend_object *object, uint32_t prop_num, zend_string *member, zval *value);

/* Copies every property but the cached string; with keep_location false, also skips file, line and trace. */
static void exception_copy_properties(zend_object *source, zend_object *copy, bool keep_location)
{
	for (uint32_t i = 0; i < source->ce->default_properties_count; i++) {
		if (i == 1 /* string */ || (!keep_location && (i == ZEND_EXCEPTION_FILE_OFF
		 || i == ZEND_EXCEPTION_LINE_OFF || i == ZEND_EXCEPTION_TRACE_OFF))) {
			continue;
		}
		zval *src = OBJ_PROP_NUM(source, i);
		zval *dst = OBJ_PROP_NUM(copy, i);
		zval_ptr_dtor(dst);
		ZVAL_COPY_VALUE_PROP(dst, src);
		zval_add_ref(dst);
	}

	if (source->properties) {
		zend_string *key;
		zval *val;
		ZEND_HASH_MAP_FOREACH_STR_KEY_VAL(source->properties, key, val) {
			if (key && Z_TYPE_P(val) != IS_INDIRECT) {
				Z_TRY_ADDREF_P(val);
				zend_hash_update(zend_std_get_properties(copy), key, val);
			}
		} ZEND_HASH_FOREACH_END();
	}
}

static zend_object *zend_signal_thrown_copy(zend_object *signal)
{
	zend_class_entry *ce = signal->ce;
	zend_object *copy = ce->create_object(ce);
	exception_copy_properties(signal, copy, false);
	return copy;
}

ZEND_API ZEND_COLD bool zend_signal_spring(const zval *value)
{
	if (!value) {
		return false;
	}
	ZVAL_DEREF(value);
	if (Z_TYPE_P(value) != IS_OBJECT || !zend_object_is_signal(Z_OBJ_P(value))) {
		return false;
	}
	GC_ADDREF(Z_OBJ_P(value));
	zend_throw_exception_internal(Z_OBJ_P(value));
	return true;
}

static void zend_signal_origin_init(zend_object *origin, zend_string *function, zend_string *file, zend_long line)
{
	ZVAL_STR(OBJ_PROP_NUM(origin, 0), function);
	ZVAL_STR(OBJ_PROP_NUM(origin, 1), file);
	ZVAL_LONG(OBJ_PROP_NUM(origin, 2), line);
	for (int i = 0; i < 3; i++) {
		Z_PROP_FLAG_P(OBJ_PROP_NUM(origin, i)) = 0;
	}
}

ZEND_API void zend_signal_enter(zend_object *exception, const zend_execute_data *frame)
{
	ZEND_ASSERT(instanceof_function(exception->ce, zend_ce_exception));

	while (frame && (!frame->func || !ZEND_USER_CODE(frame->func->type))) {
		frame = frame->prev_execute_data;
	}

	if (frame) {
		const zend_function *func = frame->func;
		zend_string *function;
		if (!func->common.function_name) {
			function = ZSTR_INIT_LITERAL("{main}", false);
		} else if (func->common.scope) {
			function = zend_create_member_string(func->common.scope->name, func->common.function_name);
		} else {
			function = zend_string_copy(func->common.function_name);
		}

		zval origin;
		object_init_ex(&origin, zend_ce_signal_origin);
		zend_signal_origin_init(Z_OBJ(origin), function,
			zend_string_copy(func->op_array.filename), frame->opline->lineno);
		zend_update_property_num_checked(zend_ce_exception, exception,
			ZEND_EXCEPTION_SIGNAL_ORIGIN_OFF, ZSTR_KNOWN(ZEND_STR_SIGNAL_ORIGIN), &origin);
	}

	if (exception->handlers == &default_exception_handlers) {
		exception->handlers = &zend_signal_exception_handlers;
	} else if (exception->handlers == &structured_exception_handlers) {
		exception->handlers = &zend_structured_signal_handlers;
	}
}

ZEND_API ZEND_COLD void zend_throw_exception_internal(zend_object *exception) /* {{{ */
{
#ifdef HAVE_DTRACE
	if (DTRACE_EXCEPTION_THROWN_ENABLED()) {
		if (exception != NULL) {
			DTRACE_EXCEPTION_THROWN(ZSTR_VAL(exception->ce->name));
		} else {
			DTRACE_EXCEPTION_THROWN(NULL);
		}
	}
#endif /* HAVE_DTRACE */

	if (exception != NULL && zend_object_is_signal(exception)) {
		zend_object *copy = zend_signal_thrown_copy(exception);
		OBJ_RELEASE(exception);
		exception = copy;
	}

	if (exception != NULL) {
		const zend_object *previous = EG(exception);
		if (previous && zend_is_unwind_exit(previous)) {
			/* Don't replace unwinding exception with different exception. */
			OBJ_RELEASE(exception);
			return;
		}

		zend_exception_set_previous(exception, EG(exception));
		EG(exception) = exception;
		if (previous) {
			return;
		}
	}
	if (!EG(current_execute_data)) {
		if (exception && (exception->ce == zend_ce_parse_error || exception->ce == zend_ce_compile_error)) {
			return;
		}
		if (EG(exception)) {
			if (Z_TYPE(EG(user_exception_handler)) != IS_UNDEF
			 && !zend_is_unwind_exit(EG(exception))
			 && !zend_is_graceful_exit(EG(exception))) {
				zend_user_exception_handler();
				if (EG(exception)) {
					zend_exception_error(EG(exception), E_ERROR);
				}
				return;
			} else {
				zend_exception_error(EG(exception), E_ERROR);
			}
			zend_bailout();
		}
		zend_error_noreturn(E_CORE_ERROR, "Exception thrown without a stack frame");
	}

	if (zend_throw_exception_hook) {
		zend_throw_exception_hook(exception);
	}

	if (is_handle_exception_set()) {
		/* no need to rethrow the exception */
		return;
	}
	EG(opline_before_exception) = EG(current_execute_data)->opline;
	EG(current_execute_data)->opline = EG(exception_op);
}
/* }}} */

ZEND_API void zend_clear_exception(void) /* {{{ */
{
	zend_object *exception;
	if (!EG(exception)) {
		return;
	}
	/* exception may have destructor */
	exception = EG(exception);
	EG(exception) = NULL;
	OBJ_RELEASE(exception);
	if (EG(current_execute_data)) {
		EG(current_execute_data)->opline = EG(opline_before_exception);
	}
#if ZEND_DEBUG
	EG(opline_before_exception) = NULL;
#endif
}
/* }}} */

/* Same as writing to OBJ_PROP_NUM() when there are no hooks,
 * but checks the offset is correct when Zend is built in debug mode.
 * This is faster than going through the regular property write routine when the offset is known at compile time. */
static void zend_update_property_num_checked(zend_class_entry *scope, zend_object *object, uint32_t prop_num, zend_string *member, zval *value)
{
	if (UNEXPECTED(object->ce->num_hooked_props > 0)) {
		/* Property may have been overridden with a hook. */
		zend_update_property_ex(scope != NULL ? scope : object->ce, object, member, value);
		zval_ptr_dtor(value);
		return;
	}
#if ZEND_DEBUG
	const zend_class_entry *old_scope = EG(fake_scope);
	EG(fake_scope) = i_get_exception_base(object);
	const zend_property_info *prop_info = zend_get_property_info(object->ce, member, true);
	ZEND_ASSERT(OBJ_PROP_TO_NUM(prop_info->offset) == prop_num);
	EG(fake_scope) = old_scope;
#endif
	zval *zv = OBJ_PROP_NUM(object, prop_num);
	zval_ptr_safe_dtor(zv);
	ZVAL_COPY_VALUE(zv, value);
}

static zend_object *zend_default_exception_new(zend_class_entry *class_type) /* {{{ */
{
	zval tmp;
	zval trace;
	zend_string *filename;

	zend_object *object = zend_objects_new(class_type);
	object_properties_init(object, class_type);

	if (creating_signal) {
		creating_signal = false;
		return object;
	}

	if (EG(current_execute_data)) {
		zend_fetch_debug_backtrace(&trace,
			false,
			EG(exception_ignore_args) ? DEBUG_BACKTRACE_IGNORE_ARGS : 0, 0);
	} else {
		ZVAL_EMPTY_ARRAY(&trace);
	}

	zend_update_property_num_checked(i_get_exception_base(object), object, ZEND_EXCEPTION_TRACE_OFF, ZSTR_KNOWN(ZEND_STR_TRACE), &trace);

	if (EXPECTED((class_type != zend_ce_parse_error && class_type != zend_ce_compile_error)
			|| !(filename = zend_get_compiled_filename()))) {
		ZVAL_STRING(&tmp, zend_get_executed_filename());
		zend_update_property_num_checked(NULL, object, ZEND_EXCEPTION_FILE_OFF, ZSTR_KNOWN(ZEND_STR_FILE), &tmp);
		ZVAL_LONG(&tmp, zend_get_executed_lineno());
		zend_update_property_num_checked(NULL, object, ZEND_EXCEPTION_LINE_OFF, ZSTR_KNOWN(ZEND_STR_LINE), &tmp);
	} else {
		ZVAL_STR_COPY(&tmp, filename);
		zend_update_property_num_checked(NULL, object, ZEND_EXCEPTION_FILE_OFF, ZSTR_KNOWN(ZEND_STR_FILE), &tmp);
		ZVAL_LONG(&tmp, zend_get_compiled_lineno());
		zend_update_property_num_checked(NULL, object, ZEND_EXCEPTION_LINE_OFF, ZSTR_KNOWN(ZEND_STR_LINE), &tmp);
	}

	return object;
}
/* }}} */

/* {{{ Clone the exception object */
ZEND_COLD ZEND_METHOD(Exception, __clone)
{
	/* __clone() is private but this is reachable with reflection */
	zend_throw_exception(NULL, "Cannot clone object using __clone()", 0);
}
/* }}} */

ZEND_API zend_result zend_update_exception_properties(INTERNAL_FUNCTION_PARAMETERS, zend_string *message, zend_long code, zval *previous)
{
	zval tmp, *object = ZEND_THIS;

	if (message) {
		ZVAL_STR_COPY(&tmp, message);
		zend_update_property_num_checked(NULL, Z_OBJ_P(object), ZEND_EXCEPTION_MESSAGE_OFF, ZSTR_KNOWN(ZEND_STR_MESSAGE), &tmp);
		if (UNEXPECTED(EG(exception))) {
			return FAILURE;
		}
	}

	if (code) {
		ZVAL_LONG(&tmp, code);
		zend_update_property_num_checked(NULL, Z_OBJ_P(object), ZEND_EXCEPTION_CODE_OFF, ZSTR_KNOWN(ZEND_STR_CODE), &tmp);
		if (UNEXPECTED(EG(exception))) {
			return FAILURE;
		}
	}

	if (previous) {
		Z_ADDREF_P(previous);
		zend_update_property_num_checked(zend_ce_exception, Z_OBJ_P(object), ZEND_EXCEPTION_PREVIOUS_OFF, ZSTR_KNOWN(ZEND_STR_PREVIOUS), previous);
		if (UNEXPECTED(EG(exception))) {
			return FAILURE;
		}
	}

	return SUCCESS;
}

/* {{{ Exception constructor */
ZEND_METHOD(Exception, __construct)
{
	zend_string *message = NULL;
	zend_long   code = 0;
	zval *previous = NULL;

	if (zend_parse_parameters(ZEND_NUM_ARGS(), "|SlO!", &message, &code, &previous, zend_ce_throwable) == FAILURE) {
		RETURN_THROWS();
	}

	if (UNEXPECTED(instanceof_function(Z_OBJCE_P(ZEND_THIS), zend_ce_structured_exception))) {
		zend_throw_error(NULL, "Cannot call %s::__construct() on structured exception %s",
			ZSTR_VAL(EX(func)->common.scope->name), ZSTR_VAL(Z_OBJCE_P(ZEND_THIS)->name));
		RETURN_THROWS();
	}

	if (zend_update_exception_properties(INTERNAL_FUNCTION_PARAM_PASSTHRU, message, code, previous) == FAILURE) {
		RETURN_THROWS();
	}
}
/* }}} */

ZEND_METHOD(Exception, signal)
{
	zval *args = NULL;
	uint32_t argc = 0;
	HashTable *named = NULL;

	ZEND_PARSE_PARAMETERS_START(0, -1)
		Z_PARAM_VARIADIC_WITH_NAMED(args, argc, named)
	ZEND_PARSE_PARAMETERS_END();

	zend_class_entry *ce = Z_CE(EX(This));
	const zend_execute_data *caller = EX(prev_execute_data);
	while (caller && (!caller->func || !ZEND_USER_CODE(caller->func->type))) {
		caller = caller->prev_execute_data;
	}
	const zend_class_entry *scope = caller ? caller->func->common.scope : NULL;

	creating_signal = true;
	zend_result status = object_init_ex(return_value, ce);
	creating_signal = false;
	if (status == FAILURE) {
		RETURN_THROWS();
	}

	zend_object *object = Z_OBJ_P(return_value);
	zend_function *constructor = ce->constructor;
	if (constructor
	 && !(constructor->common.fn_flags & ZEND_ACC_PUBLIC)
	 && !zend_check_method_accessible(constructor, scope)) {
		zend_throw_error(NULL, "Call to %s %pS::__construct() from %s%s",
			zend_visibility_string(constructor->common.fn_flags),
			constructor->common.scope->name,
			scope ? "scope " : "global scope",
			scope ? ZSTR_VAL(scope->name) : "");
		zend_object_store_ctor_failed(object);
		zval_ptr_dtor(return_value);
		ZVAL_NULL(return_value);
		RETURN_THROWS();
	}

	if (constructor) {
		zval retval;
		zend_call_known_function(constructor, object, ce, &retval, argc, args, named);
		if (Z_TYPE(retval) == IS_UNDEF) {
			zend_object_store_ctor_failed(object);
			zval_ptr_dtor(return_value);
			ZVAL_NULL(return_value);
			RETURN_THROWS();
		}
		zval_ptr_dtor(&retval);
	}

	zend_signal_enter(object, EX(prev_execute_data));
}

ZEND_METHOD(SignalOrigin, __construct)
{
	zend_string *function, *file;
	zend_long line;

	ZEND_PARSE_PARAMETERS_START(3, 3)
		Z_PARAM_STR(function)
		Z_PARAM_STR(file)
		Z_PARAM_LONG(line)
	ZEND_PARSE_PARAMETERS_END();

	zend_object *object = Z_OBJ_P(ZEND_THIS);
	zend_update_property_str(zend_ce_signal_origin, object, "function", strlen("function"), function);
	zend_update_property_str(zend_ce_signal_origin, object, "file", strlen("file"), file);
	zend_update_property_long(zend_ce_signal_origin, object, "line", strlen("line"), line);
}

/* {{{ Exception unserialize checks */
#define CHECK_EXC_TYPE(id, type_mask) \
	pvalue = zend_read_property_ex(i_get_exception_base(Z_OBJ_P(object)), Z_OBJ_P(object), ZSTR_KNOWN(id), 1, &value); \
	ZVAL_DEREF(pvalue); \
	if (Z_TYPE_P(pvalue) != IS_NULL && !((type_mask) & (1u << Z_TYPE_P(pvalue)))) { \
		zend_unset_property(i_get_exception_base(Z_OBJ_P(object)), Z_OBJ_P(object), ZSTR_VAL(ZSTR_KNOWN(id)), ZSTR_LEN(ZSTR_KNOWN(id))); \
	}

ZEND_METHOD(Exception, __wakeup)
{
	ZEND_PARSE_PARAMETERS_NONE();

	zval value, *pvalue;
	zval *object = ZEND_THIS;
	CHECK_EXC_TYPE(ZEND_STR_MESSAGE, MAY_BE_STRING);
	CHECK_EXC_TYPE(ZEND_STR_CODE,    MAY_BE_LONG | MAY_BE_STRING);
	/* The type of all other properties is enforced through typed properties. */
}
/* }}} */

/* {{{ ErrorException constructor */
ZEND_METHOD(ErrorException, __construct)
{
	zend_string *message = NULL, *filename = NULL;
	zend_long   code = 0, severity = E_ERROR, lineno;
	bool lineno_is_null = true;
	zval   tmp, *object, *previous = NULL;

	if (zend_parse_parameters(ZEND_NUM_ARGS(), "|SllS!l!O!", &message, &code, &severity, &filename, &lineno, &lineno_is_null, &previous, zend_ce_throwable) == FAILURE) {
		RETURN_THROWS();
	}

	if (UNEXPECTED(instanceof_function(Z_OBJCE_P(ZEND_THIS), zend_ce_structured_exception))) {
		zend_throw_error(NULL, "Cannot call ErrorException::__construct() on structured exception %s",
			ZSTR_VAL(Z_OBJCE_P(ZEND_THIS)->name));
		RETURN_THROWS();
	}

	object = ZEND_THIS;

	if (zend_update_exception_properties(INTERNAL_FUNCTION_PARAM_PASSTHRU, message, code, previous) == FAILURE) {
		RETURN_THROWS();
	}

	ZVAL_LONG(&tmp, severity);
	zend_update_property_ex(zend_ce_exception, Z_OBJ_P(object), ZSTR_KNOWN(ZEND_STR_SEVERITY), &tmp);
	if (UNEXPECTED(EG(exception))) {
		RETURN_THROWS();
	}

	if (filename) {
		ZVAL_STR_COPY(&tmp, filename);
		zend_update_property_num_checked(NULL, Z_OBJ_P(object), ZEND_EXCEPTION_FILE_OFF, ZSTR_KNOWN(ZEND_STR_FILE), &tmp);
		if (UNEXPECTED(EG(exception))) {
			RETURN_THROWS();
		}
	}

	if (!lineno_is_null) {
		ZVAL_LONG(&tmp, lineno);
		zend_update_property_num_checked(NULL, Z_OBJ_P(object), ZEND_EXCEPTION_LINE_OFF, ZSTR_KNOWN(ZEND_STR_LINE), &tmp);
		if (UNEXPECTED(EG(exception))) {
			RETURN_THROWS();
		}
	} else if (filename) {
		ZVAL_LONG(&tmp, 0);
		zend_update_property_num_checked(NULL, Z_OBJ_P(object), ZEND_EXCEPTION_LINE_OFF, ZSTR_KNOWN(ZEND_STR_LINE), &tmp);
		if (UNEXPECTED(EG(exception))) {
			RETURN_THROWS();
		}
	}
}
/* }}} */

#define GET_PROPERTY(object, id) \
	zend_read_property_ex(i_get_exception_base(Z_OBJ_P(object)), Z_OBJ_P(object), ZSTR_KNOWN(id), 0, &rv)
#define GET_PROPERTY_SILENT(object, id) \
	zend_read_property_ex(i_get_exception_base(Z_OBJ_P(object)), Z_OBJ_P(object), ZSTR_KNOWN(id), 1, &rv)

static zval *structured_prop(zend_object *object, zend_string *name)
{
	const zend_property_info *info = zend_hash_find_ptr(&object->ce->properties_info, name);
	ZEND_ASSERT(info && !(info->flags & ZEND_ACC_STATIC));
	return OBJ_PROP(object, info->offset);
}

static bool structured_is_case(const zend_object *object)
{
	return object->handlers == &zend_structured_case_handlers;
}

static zend_object *structured_case_of(zend_object *object)
{
	zval *value = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CASE));
	ZVAL_DEREF(value);
	return Z_TYPE_P(value) == IS_OBJECT ? Z_OBJ_P(value) : NULL;
}

static zend_string *structured_case_name(zend_object *case_object)
{
	zend_string *name;
	zend_class_constant *c;
	ZEND_HASH_MAP_FOREACH_STR_KEY_PTR(CE_CONSTANTS_TABLE(case_object->ce), name, c) {
		if ((ZEND_CLASS_CONST_FLAGS(c) & ZEND_CLASS_CONST_IS_CASE)
		 && Z_TYPE(c->value) == IS_OBJECT && Z_OBJ(c->value) == case_object) {
			return name;
		}
	} ZEND_HASH_FOREACH_END();
	return NULL;
}

/* FQCN[::Case] */
static zend_string *structured_prefix(zend_object *object)
{
	zend_object *case_object = structured_case_of(object);
	zend_string *case_name = case_object ? structured_case_name(case_object) : NULL;
	if (!case_name) {
		return zend_string_copy(object->ce->name);
	}
	return zend_create_member_string(object->ce->name, case_name);
}

static zend_object *exception_signal_origin(zend_object *object)
{
	if (!instanceof_function(object->ce, zend_ce_exception)) {
		return NULL;
	}
	zval *origin = OBJ_PROP_NUM(object, ZEND_EXCEPTION_SIGNAL_ORIGIN_OFF);
	ZVAL_DEREF(origin);
	return Z_TYPE_P(origin) == IS_OBJECT ? Z_OBJ_P(origin) : NULL;
}

/* While a Signal, file and line fall back to the origin. */
static void exception_location(zval *exception, zend_string **file, zend_long *line)
{
	zval rv;
	*file = zval_get_string(GET_PROPERTY_SILENT(exception, ZEND_STR_FILE));
	*line = zval_get_long(GET_PROPERTY_SILENT(exception, ZEND_STR_LINE));

	if (!zend_object_is_signal(Z_OBJ_P(exception))) {
		return;
	}
	zend_object *origin = exception_signal_origin(Z_OBJ_P(exception));
	if (!origin) {
		return;
	}
	if (ZSTR_LEN(*file) == 0) {
		zend_string_release(*file);
		*file = zval_get_string(OBJ_PROP_NUM(origin, 1));
	}
	if (*line == 0) {
		*line = zval_get_long(OBJ_PROP_NUM(origin, 2));
	}
}

/* {{{ Get the file in which the exception occurred */
ZEND_METHOD(Exception, getFile)
{
	zval *prop, rv;

	ZEND_PARSE_PARAMETERS_NONE();

	prop = GET_PROPERTY(ZEND_THIS, ZEND_STR_FILE);
	if (zend_object_is_signal(Z_OBJ_P(ZEND_THIS))) {
		zend_string *file;
		zend_long line;
		exception_location(ZEND_THIS, &file, &line);
		RETURN_STR(file);
	}
	RETURN_STR(zval_get_string(prop));
}
/* }}} */

/* {{{ Get the line in which the exception occurred */
ZEND_METHOD(Exception, getLine)
{
	zval *prop, rv;

	ZEND_PARSE_PARAMETERS_NONE();

	prop = GET_PROPERTY(ZEND_THIS, ZEND_STR_LINE);
	if (zend_object_is_signal(Z_OBJ_P(ZEND_THIS))) {
		zend_string *file;
		zend_long line;
		exception_location(ZEND_THIS, &file, &line);
		zend_string_release(file);
		RETURN_LONG(line);
	}
	RETURN_LONG(zval_get_long(prop));
}
/* }}} */

/* {{{ Get the exception message */
ZEND_METHOD(Exception, getMessage)
{
	zval *prop, rv;

	ZEND_PARSE_PARAMETERS_NONE();

	prop = GET_PROPERTY(ZEND_THIS, ZEND_STR_MESSAGE);
	RETURN_STR(zval_get_string(prop));
}
/* }}} */

/* {{{ Get the exception code */
ZEND_METHOD(Exception, getCode)
{
	zval *prop, rv;

	ZEND_PARSE_PARAMETERS_NONE();

	prop = GET_PROPERTY(ZEND_THIS, ZEND_STR_CODE);
	ZVAL_COPY_DEREF(return_value, prop);
}
/* }}} */

/* {{{ Get the stack trace for the location in which the exception occurred */
ZEND_METHOD(Exception, getTrace)
{
	zval *prop, rv;

	ZEND_PARSE_PARAMETERS_NONE();

	prop = GET_PROPERTY(ZEND_THIS, ZEND_STR_TRACE);
	ZVAL_COPY_DEREF(return_value, prop);
}
/* }}} */

/* {{{ Get the exception severity */
ZEND_METHOD(ErrorException, getSeverity)
{
	zval *prop, rv;

	ZEND_PARSE_PARAMETERS_NONE();

	prop = GET_PROPERTY(ZEND_THIS, ZEND_STR_SEVERITY);
	ZVAL_COPY_DEREF(return_value, prop);
}
/* }}} */

#define TRACE_APPEND_KEY(key) do {                                          \
		tmp = zend_hash_find(ht, key);                                      \
		if (tmp) {                                                          \
			if (UNEXPECTED(Z_TYPE_P(tmp) != IS_STRING)) {                   \
				zend_error(E_WARNING, "Value for %pS is not a string",      \
					key);                                                   \
				smart_str_appends(str, "[unknown]");                        \
			} else {                                                        \
				smart_str_append(str, Z_STR_P(tmp));                        \
			}                                                               \
		} \
	} while (0)

static void build_trace_args(zval *arg, smart_str *str) /* {{{ */
{
	/* the trivial way would be to do
	 * convert_to_string(arg);
	 * append it and kill the now tmp arg.
	 * but that could cause some E_NOTICE and also damn long lines.
	 */

	ZVAL_DEREF(arg);

	if (smart_str_append_zval(str, arg, EG(exception_string_param_max_len)) != SUCCESS) {
		switch (Z_TYPE_P(arg)) {
			case IS_RESOURCE:
				smart_str_appends(str, "Resource id #");
				smart_str_append_long(str, Z_RES_HANDLE_P(arg));
				break;
			case IS_ARRAY:
				smart_str_appends(str, "Array");
				break;
			case IS_OBJECT: {
				zend_string *class_name = Z_OBJ_HANDLER_P(arg, get_class_name)(Z_OBJ_P(arg));
				smart_str_appends(str, "Object(");
				/* cut off on NULL byte ... class@anonymous */
				smart_str_appends(str, ZSTR_VAL(class_name));
				smart_str_appends(str, ")");
				zend_string_release_ex(class_name, 0);
				break;
			}
		}
	}
}
/* }}} */

static void build_trace_args_list(zval *tmp, smart_str *str) /* {{{ */
{
	if (UNEXPECTED(Z_TYPE_P(tmp) != IS_ARRAY)) {
		/* only happens w/ reflection abuse (Zend/tests/bug63762.phpt) */
		zend_error(E_WARNING, "args element is not an array");
		return;
	}

	bool first = true;
	ZEND_HASH_FOREACH_STR_KEY_VAL(Z_ARRVAL_P(tmp), zend_string *name, zval *arg) {
		if (!first) {
			smart_str_appends(str, ", ");
		}
		first = false;
		if (name) {
			smart_str_append(str, name);
			smart_str_appends(str, ": ");
		}
		build_trace_args(arg, str);
	} ZEND_HASH_FOREACH_END();
}
/* }}} */

static void build_trace_string(smart_str *str, const HashTable *ht, uint32_t num) /* {{{ */
{
	zval *file, *tmp;

	smart_str_appendc(str, '#');
	smart_str_append_long(str, num);
	smart_str_appendc(str, ' ');

	file = zend_hash_find_known_hash(ht, ZSTR_KNOWN(ZEND_STR_FILE));
	if (file) {
		if (UNEXPECTED(Z_TYPE_P(file) != IS_STRING)) {
			zend_error(E_WARNING, "File name is not a string");
			smart_str_appends(str, "[unknown file]: ");
		} else{
			zend_long line = 0;
			tmp = zend_hash_find_known_hash(ht, ZSTR_KNOWN(ZEND_STR_LINE));
			if (tmp) {
				if (EXPECTED(Z_TYPE_P(tmp) == IS_LONG)) {
					line = Z_LVAL_P(tmp);
				} else {
					zend_error(E_WARNING, "Line is not an int");
				}
			}
			smart_str_append(str, Z_STR_P(file));
			smart_str_appendc(str, '(');
			smart_str_append_long(str, line);
			smart_str_appends(str, "): ");
		}
	} else {
		smart_str_appends(str, "[internal function]: ");
	}
	const zval *class_name = zend_hash_find(ht, ZSTR_KNOWN(ZEND_STR_CLASS));
	if (class_name) {
		if (UNEXPECTED(Z_TYPE_P(class_name) != IS_STRING)) {
			zend_error(E_WARNING, "Value for class is not a string");
			smart_str_appends(str, "[unknown]");
		} else {
			/* cut off on NULL byte ... class@anonymous */
			smart_str_appends(str, Z_STRVAL_P(class_name));
		}
	}
	TRACE_APPEND_KEY(ZSTR_KNOWN(ZEND_STR_TYPE));
	TRACE_APPEND_KEY(ZSTR_KNOWN(ZEND_STR_FUNCTION));
	smart_str_appendc(str, '(');
	tmp = zend_hash_find_known_hash(ht, ZSTR_KNOWN(ZEND_STR_ARGS));
	if (tmp) {
		build_trace_args_list(tmp, str);
	}
	smart_str_appends(str, ")\n");
}
/* }}} */

/* {{{ Gets the function arguments printed as a string from a backtrace frame. */
ZEND_API zend_string *zend_trace_function_args_to_string(const HashTable *frame) {
	smart_str str = {0};

	zval *tmp = zend_hash_find_known_hash(frame, ZSTR_KNOWN(ZEND_STR_ARGS));
	if (tmp) {
		build_trace_args_list(tmp, &str);
	}

	return smart_str_extract(&str);
}
/* }}} */

/* {{{ Gets the currently executing function's arguments as a string. Used by php_verror. */
ZEND_API zend_string *zend_trace_current_function_args_string(void) {
	zend_string *dynamic_params = NULL;
	/* Special case: require_once/include_once aren't functions, but we
	 * want to capture their arguments anyways, for i.e. file not found.
	 */
	zend_execute_data *execute_data = EG(current_execute_data);
	if (execute_data && execute_data->func
			&& ZEND_USER_CODE(execute_data->func->common.type)
			&& (execute_data->opline->opcode == ZEND_INCLUDE_OR_EVAL)) {
		zval *inc_filename;

		switch (execute_data->opline->op1_type) {
			/* op1 may be CONST, TMP or CV; RT_CONSTANT() is only valid for the former. */
			case IS_CONST:
				inc_filename = RT_CONSTANT(execute_data->opline, execute_data->opline->op1);
				break;
			default:
				inc_filename = EX_VAR(execute_data->opline->op1.var);
		}

		smart_str str = {0};
		build_trace_args(inc_filename, &str);
		return smart_str_extract(&str);
	}

	/* get a backtrace to snarf function args */
	zval backtrace;
	zend_fetch_debug_backtrace(&backtrace, /* skip_last */ false, /* options */ 0, /* limit */ 1);
	/* can fail esp if low memory condition */
	if (Z_TYPE(backtrace) == IS_ARRAY) {
		zval *first_frame = zend_hash_index_find(Z_ARRVAL(backtrace), 0);
		if (first_frame) {
			dynamic_params = zend_trace_function_args_to_string(Z_ARRVAL_P(first_frame));
		}
	}
	zval_ptr_dtor(&backtrace);
	return dynamic_params;
}
/* }}} */

ZEND_API zend_string *zend_trace_to_string(const HashTable *trace, bool include_main) {
	zend_ulong index;
	zval *frame;
	uint32_t num = 0;
	smart_str str = {0};

	ZEND_HASH_FOREACH_NUM_KEY_VAL(trace, index, frame) {
		if (UNEXPECTED(Z_TYPE_P(frame) != IS_ARRAY)) {
			zend_error(E_WARNING, "Expected array for frame " ZEND_ULONG_FMT, index);
			continue;
		}

		build_trace_string(&str, Z_ARRVAL_P(frame), num++);
	} ZEND_HASH_FOREACH_END();

	if (include_main) {
		smart_str_appendc(&str, '#');
		smart_str_append_long(&str, num);
		smart_str_appends(&str, " {main}");
	}

	smart_str_0(&str);
	return str.s ? str.s : ZSTR_EMPTY_ALLOC();
}

/* {{{ Obtain the backtrace for the exception as a string (instead of an array) */
ZEND_METHOD(Exception, getTraceAsString)
{

	ZEND_PARSE_PARAMETERS_NONE();

	zval *object = ZEND_THIS;
	zend_class_entry *base_ce = i_get_exception_base(Z_OBJ_P(object));
	zval rv;
	const zval *trace = zend_read_property_ex(base_ce, Z_OBJ_P(object), ZSTR_KNOWN(ZEND_STR_TRACE), 1, &rv);
	if (EG(exception)) {
		RETURN_THROWS();
	}

	ZVAL_DEREF(trace);
	/* Type should be guaranteed by property type. */
	ZEND_ASSERT(Z_TYPE_P(trace) == IS_ARRAY);
	RETURN_NEW_STR(zend_trace_to_string(Z_ARRVAL_P(trace), /* include_main */ true));
}
/* }}} */

/* {{{ Return previous Throwable or NULL. */
ZEND_METHOD(Exception, getPrevious)
{
	zval rv;

	ZEND_PARSE_PARAMETERS_NONE();

	ZVAL_COPY_DEREF(return_value, GET_PROPERTY_SILENT(ZEND_THIS, ZEND_STR_PREVIOUS));
} /* }}} */

/* {{{ Obtain the string representation of the Exception object */
ZEND_METHOD(Exception, __toString)
{
	zval trace, *exception;
	zend_class_entry *base_ce;
	zend_string *str;
	zval rv, tmp;

	ZEND_PARSE_PARAMETERS_NONE();

	str = ZSTR_EMPTY_ALLOC();

	exception = ZEND_THIS;
	base_ce = i_get_exception_base(Z_OBJ_P(exception));

	/* As getTraceAsString method is final we can grab it once */
	zend_function *getTraceAsString = zend_hash_str_find_ptr(&base_ce->function_table, ZEND_STRL("gettraceasstring"));
	ZEND_ASSERT(getTraceAsString && "Method getTraceAsString must exist");


	zend_fcall_info fci;
	fci.size = sizeof(fci);
	fci.retval = &trace;
	fci.param_count = 0;
	fci.params = NULL;
	fci.named_params = NULL;

	zend_fcall_info_cache fcc;
	fcc.function_handler = getTraceAsString;
	fcc.called_scope = base_ce;
	fcc.closure = NULL;

	while (exception && Z_TYPE_P(exception) == IS_OBJECT && instanceof_function(Z_OBJCE_P(exception), zend_ce_throwable)) {
		zend_string *prev_str = str;
		zend_string *message = zval_get_string(GET_PROPERTY(exception, ZEND_STR_MESSAGE));
		zend_string *file;
		zend_long line;
		exception_location(exception, &file, &line);

		fcc.object = Z_OBJ_P(exception);
		zend_call_function(&fci, &fcc);

		if (Z_TYPE(trace) != IS_STRING) {
			zval_ptr_dtor(&trace);
			ZVAL_UNDEF(&trace);
		}

		if ((Z_OBJCE_P(exception) == zend_ce_type_error || Z_OBJCE_P(exception) == zend_ce_argument_count_error) && strstr(ZSTR_VAL(message), ", called in ")) {
			zend_string *real_message = zend_strpprintf(0, "%pS and defined", message);
			zend_string_release_ex(message, 0);
			message = real_message;
		}

		zend_string *tmp_trace = (Z_TYPE(trace) == IS_STRING && Z_STRLEN(trace))
			? zend_string_copy(Z_STR(trace))
			: ZSTR_INIT_LITERAL("#0 {main}\n", false);

		smart_str buf = {0};
		zend_string *prefix = instanceof_function(Z_OBJCE_P(exception), zend_ce_structured_exception)
			? structured_prefix(Z_OBJ_P(exception))
			: zend_string_copy(Z_OBJCE_P(exception)->name);
		smart_str_append(&buf, prefix);
		if (ZSTR_LEN(message) > 0 && !zend_string_equals(message, prefix)) {
			smart_str_appends(&buf, ": ");
			smart_str_append(&buf, message);
		}
		zend_string_release(prefix);
		zend_object *origin = exception_signal_origin(Z_OBJ_P(exception));
		if (origin) {
			const zend_string *function = Z_STR_P(OBJ_PROP_NUM(origin, 0));
			smart_str_appends(&buf, " (from ");
			smart_str_append(&buf, function);
			if (!zend_string_equals_literal(function, "{main}")) {
				smart_str_appends(&buf, "()");
			}
			smart_str_appends(&buf, " at ");
			smart_str_append(&buf, Z_STR_P(OBJ_PROP_NUM(origin, 1)));
			smart_str_appendc(&buf, ':');
			smart_str_append_long(&buf, Z_LVAL_P(OBJ_PROP_NUM(origin, 2)));
			smart_str_appendc(&buf, ')');
		}
		if (!zend_object_is_signal(Z_OBJ_P(exception))) {
			smart_str_appends(&buf, " in ");
			smart_str_append(&buf, file);
			smart_str_appendc(&buf, ':');
			smart_str_append_long(&buf, line);
		}
		smart_str_appends(&buf, "\nStack trace:\n");
		smart_str_append(&buf, tmp_trace);
		if (ZSTR_LEN(prev_str)) {
			smart_str_appends(&buf, "\n\nNext ");
			smart_str_append(&buf, prev_str);
		}
		str = smart_str_extract(&buf);
		zend_string_release_ex(tmp_trace, false);

		zend_string_release_ex(prev_str, 0);
		zend_string_release_ex(message, 0);
		zend_string_release_ex(file, 0);
		zval_ptr_dtor(&trace);

		Z_PROTECT_RECURSION_P(exception);
		exception = GET_PROPERTY(exception, ZEND_STR_PREVIOUS);
		ZVAL_DEREF(exception);
		if (Z_TYPE_P(exception) == IS_OBJECT && Z_IS_RECURSIVE_P(exception)) {
			break;
		}
	}

	exception = ZEND_THIS;
	/* Reset apply counts */
	zend_class_entry *previous_base_ce;
	while (Z_TYPE_P(exception) == IS_OBJECT && (previous_base_ce = i_get_exception_base(Z_OBJ_P(exception))) && instanceof_function(Z_OBJCE_P(exception), previous_base_ce)) {
		if (Z_IS_RECURSIVE_P(exception)) {
			Z_UNPROTECT_RECURSION_P(exception);
		} else {
			break;
		}
		exception = GET_PROPERTY(exception, ZEND_STR_PREVIOUS);
		ZVAL_DEREF(exception);
	}

	/* We store the result in the private property string so we can access
	 * the result in uncaught exception handlers without memleaks. */
	if (!structured_is_case(Z_OBJ_P(ZEND_THIS))) {
		ZVAL_STR(&tmp, str);
		zend_update_property_ex(base_ce, Z_OBJ_P(ZEND_THIS), ZSTR_KNOWN(ZEND_STR_STRING), &tmp);
	}

	RETURN_STR(str);
}
/* }}} */

static void signal_spring(zend_object *object)
{
	GC_ADDREF(object);
	zend_throw_exception_internal(object);
}

static bool signal_property_missing(zend_object *object, zend_string *name)
{
	const zend_property_info *info = zend_get_property_info(object->ce, name, true);
	if (info == ZEND_WRONG_PROPERTY_INFO) {
		return true;
	}
	if (info) {
		return false;
	}
	return !object->properties || !zend_hash_find(object->properties, name);
}

static zval *signal_read_property(zend_object *object, zend_string *name, int type, void **cache_slot, zval *rv)
{
	if (type != BP_VAR_IS && !object->ce->__get && signal_property_missing(object, name)) {
		signal_spring(object);
		return &EG(uninitialized_zval);
	}
	return zend_std_read_property(object, name, type, cache_slot, rv);
}

static zval *signal_write_property(zend_object *object, zend_string *name, zval *value, void **cache_slot)
{
	if (!object->ce->__set && signal_property_missing(object, name)) {
		signal_spring(object);
		return &EG(error_zval);
	}
	return zend_std_write_property(object, name, value, cache_slot);
}

static zval *signal_get_property_ptr_ptr(zend_object *object, zend_string *name, int type, void **cache_slot)
{
	if (type != BP_VAR_IS && !object->ce->__get && !object->ce->__set && signal_property_missing(object, name)) {
		signal_spring(object);
		return &EG(error_zval);
	}
	return zend_std_get_property_ptr_ptr(object, name, type, cache_slot);
}

static zend_function *signal_get_method(zend_object **object_ptr, zend_string *name, const zval *key)
{
	zend_object *object = *object_ptr;
	bool had_exception = EG(exception) != NULL;
	zend_function *fbc = zend_std_get_method(object_ptr, name, key);
	if (fbc || had_exception) {
		return fbc;
	}
	/* Only a call springs the trap; method_exists() and is_callable() inspect. */
	const zend_execute_data *ex = EG(current_execute_data);
	if (!ex || !ex->func || !ZEND_USER_CODE(ex->func->type) || ex->opline->opcode != ZEND_INIT_METHOD_CALL) {
		return NULL;
	}
	if (EG(exception)) {
		zend_clear_exception();
	}
	signal_spring(object);
	return NULL;
}

static zend_result signal_do_operation(uint8_t opcode, zval *result, zval *op1, zval *op2)
{
	if (opcode == ZEND_CONCAT) {
		return FAILURE;
	}
	zval *signal = Z_TYPE_P(op1) == IS_OBJECT && zend_object_is_signal(Z_OBJ_P(op1)) ? op1 : op2;
	signal_spring(Z_OBJ_P(signal));
	if (result != op1) {
		ZVAL_NULL(result);
	}
	return SUCCESS;
}

static zval *signal_read_dimension(zend_object *object, zval *offset, int type, zval *rv)
{
	signal_spring(object);
	return NULL;
}

static void signal_write_dimension(zend_object *object, zval *offset, zval *value)
{
	signal_spring(object);
}

static int signal_has_dimension(zend_object *object, zval *offset, int check_empty)
{
	signal_spring(object);
	return 0;
}

static void signal_unset_dimension(zend_object *object, zval *offset)
{
	signal_spring(object);
}

static zend_result signal_cast_object(zend_object *object, zval *result, int type)
{
	switch (type) {
		case _IS_BOOL:
			ZVAL_FALSE(result);
			return SUCCESS;
		case IS_LONG:
		case IS_DOUBLE:
		case _IS_NUMBER:
			if (!EG(exception)) {
				signal_spring(object);
			}
			if (type == IS_DOUBLE) {
				ZVAL_DOUBLE(result, 0);
			} else {
				ZVAL_LONG(result, 0);
			}
			return SUCCESS;
		default:
			return zend_std_cast_object_tostring(object, result, type);
	}
}

/* {{{ Structured exceptions */
static bool structured_has_cases(zend_class_entry *ce)
{
	zend_class_constant *c;
	ZEND_HASH_MAP_FOREACH_PTR(CE_CONSTANTS_TABLE(ce), c) {
		if (ZEND_CLASS_CONST_FLAGS(c) & ZEND_CLASS_CONST_IS_CASE) {
			return true;
		}
	} ZEND_HASH_FOREACH_END();
	return false;
}

static bool structured_placeholder_char(char c)
{
	return (c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') || (c >= '0' && c <= '9') || c == '_' || c == '.';
}

#define STRUCTURED_FORMAT_DEPTH 3

typedef enum {
	FORMAT_OK,
	FORMAT_DISCARD, /* user code threw: the value is dropped, the exception discarded */
	FORMAT_ABORT,   /* exit() */
} structured_format_result;

static structured_format_result structured_format_caught(void)
{
	if (zend_is_unwind_exit(EG(exception)) || zend_is_graceful_exit(EG(exception))) {
		return FORMAT_ABORT;
	}
	zend_clear_exception();
	return FORMAT_DISCARD;
}

static void structured_format_quoted(smart_str *out, const zend_string *str)
{
	smart_str_appendc(out, '"');
	for (size_t i = 0; i < ZSTR_LEN(str); i++) {
		char c = ZSTR_VAL(str)[i];
		if (c == '"' || c == '\\') {
			smart_str_appendc(out, '\\');
		}
		smart_str_appendc(out, c);
	}
	smart_str_appendc(out, '"');
}

/* Text from strings, Stringable and dates is quoted inside arrays. */
static void structured_format_text(smart_str *out, zend_string *str, bool nested)
{
	if (nested) {
		structured_format_quoted(out, str);
	} else {
		smart_str_append(out, str);
	}
}

static zend_class_entry *structured_format_class(const char *lcname, size_t len)
{
	return zend_hash_str_find_ptr(EG(class_table), lcname, len);
}

static structured_format_result structured_format_value(smart_str *out, zval *value, uint32_t depth);

static structured_format_result structured_format_object(smart_str *out, zend_object *object, uint32_t depth)
{
	zend_class_entry *ce = object->ce;
	bool nested = depth > 0;
	zval rv;

	if (ce->ce_flags & ZEND_ACC_ENUM) {
		smart_str_append(out, ce->name);
		smart_str_appends(out, "::");
		smart_str_append(out, Z_STR_P(zend_enum_fetch_case_name(object)));
		return FORMAT_OK;
	}

	if (instanceof_function(ce, zend_ce_throwable)) {
		/* Never the trace. */
		zend_string *prefix = instanceof_function(ce, zend_ce_structured_exception)
			? structured_prefix(object) : zend_string_copy(ce->name);
		if (structured_is_active(object)) {
			smart_str_append(out, prefix);
			zend_string_release(prefix);
			return FORMAT_OK;
		}
		zval *message = zend_read_property_ex(i_get_exception_base(object), object, ZSTR_KNOWN(ZEND_STR_MESSAGE), 1, &rv);
		if (EG(exception)) {
			zend_string_release(prefix);
			return structured_format_caught();
		}
		smart_str_append(out, prefix);
		if (Z_TYPE_P(message) == IS_STRING && Z_STRLEN_P(message) && !zend_string_equals(Z_STR_P(message), prefix)) {
			smart_str_appends(out, ": ");
			smart_str_append(out, Z_STR_P(message));
		}
		zend_string_release(prefix);
		return FORMAT_OK;
	}

	if (ce->__tostring) {
		zval tmp;
		ZVAL_OBJ(&tmp, object);
		zend_string *str = zval_try_get_string_func(&tmp);
		if (!str) {
			return structured_format_caught();
		}
		structured_format_text(out, str, nested);
		zend_string_release(str);
		return FORMAT_OK;
	}

	zend_class_entry *date_ce = structured_format_class(ZEND_STRL("datetimeinterface"));
	if (date_ce && instanceof_function(ce, date_ce)) {
		zval format, result;
		ZVAL_STRINGL(&format, "Y-m-d\\TH:i:sP", sizeof("Y-m-d\\TH:i:sP") - 1);
		zend_call_method_with_1_params(object, ce, NULL, "format", &result, &format);
		zval_ptr_dtor(&format);
		if (EG(exception)) {
			zval_ptr_dtor(&result);
			return structured_format_caught();
		}
		if (Z_TYPE(result) == IS_STRING) {
			structured_format_text(out, Z_STR(result), nested);
		} else {
			smart_str_append(out, ce->name);
		}
		zval_ptr_dtor(&result);
		return FORMAT_OK;
	}

	zend_class_entry *json_ce = structured_format_class(ZEND_STRL("jsonserializable"));
	if (json_ce && instanceof_function(ce, json_ce)) {
		if (depth >= STRUCTURED_FORMAT_DEPTH) {
			smart_str_appends(out, "[...]");
			return FORMAT_OK;
		}
		if (structured_is_active(object)) {
			smart_str_appends(out, "*RECURSION*");
			return FORMAT_OK;
		}
		zval result;
		structured_enter(object);
		zend_call_method_with_0_params(object, ce, NULL, "jsonserialize", &result);
		if (EG(exception)) {
			structured_leave(object);
			zval_ptr_dtor(&result);
			return structured_format_caught();
		}
		structured_format_result status = structured_format_value(out, &result, depth + 1);
		structured_leave(object);
		zval_ptr_dtor(&result);
		return status;
	}

	smart_str_append(out, ce->name);
	return FORMAT_OK;
}

/* depth 0 is the context value itself. */
static structured_format_result structured_format_value(smart_str *out, zval *value, uint32_t depth)
{
	ZVAL_DEREF(value);
	switch (Z_TYPE_P(value)) {
		case IS_STRING:
			structured_format_text(out, Z_STR_P(value), depth > 0);
			return FORMAT_OK;
		case IS_LONG:
			smart_str_append_long(out, Z_LVAL_P(value));
			return FORMAT_OK;
		case IS_DOUBLE:
			smart_str_append_double(out, Z_DVAL_P(value), -1, true);
			return FORMAT_OK;
		case IS_TRUE:
			smart_str_appends(out, "true");
			return FORMAT_OK;
		case IS_FALSE:
			smart_str_appends(out, "false");
			return FORMAT_OK;
		case IS_NULL:
			smart_str_appends(out, "null");
			return FORMAT_OK;
		case IS_RESOURCE: {
			const char *type = zend_rsrc_list_get_rsrc_type(Z_RES_P(value));
			smart_str_appends(out, type ? type : "Unknown");
			smart_str_appendc(out, '#');
			smart_str_append_long(out, Z_RES_HANDLE_P(value));
			return FORMAT_OK;
		}
		case IS_OBJECT:
			return structured_format_object(out, Z_OBJ_P(value), depth);
		case IS_ARRAY: {
			if (depth >= STRUCTURED_FORMAT_DEPTH) {
				smart_str_appends(out, "[...]");
				return FORMAT_OK;
			}
			HashTable *array = Z_ARRVAL_P(value);
			if (structured_is_active(array)) {
				smart_str_appends(out, "*RECURSION*");
				return FORMAT_OK;
			}
			bool list = zend_array_is_list(array);
			bool first = true;
			zend_ulong index;
			zend_string *key;
			zval *element;
			smart_str_appendc(out, list ? '[' : '{');
			structured_enter(array);
			ZEND_HASH_FOREACH_KEY_VAL(array, index, key, element) {
				if (!first) {
					smart_str_appends(out, ", ");
				}
				first = false;
				if (!list) {
					if (key) {
						structured_format_quoted(out, key);
					} else {
						smart_str_appendc(out, '"');
						smart_str_append_long(out, (zend_long) index);
						smart_str_appendc(out, '"');
					}
					smart_str_appends(out, ": ");
				}
				structured_format_result status = structured_format_value(out, element, depth + 1);
				if (status != FORMAT_OK) {
					structured_leave(array);
					return status;
				}
			} ZEND_HASH_FOREACH_END();
			structured_leave(array);
			smart_str_appendc(out, list ? ']' : '}');
			return FORMAT_OK;
		}
		default:
			ZEND_UNREACHABLE();
			return FORMAT_DISCARD;
	}
}

/* PSR-3: {key} is replaced by the formatted context value; a missing (or discarded) one stays literal.
 * \{ and \} are literal braces. */
static zend_string *structured_interpolate(const zend_string *template, HashTable *context)
{
	smart_str out = {0};
	const char *p = ZSTR_VAL(template);
	const char *end = p + ZSTR_LEN(template);

	while (p < end) {
		const char *open = p;
		while (open < end && *open != '{' && !(*open == '\\' && open + 1 < end && (open[1] == '{' || open[1] == '}'))) {
			open++;
		}
		if (open == end) {
			break;
		}
		if (*open == '\\') {
			smart_str_appendl(&out, p, open - p);
			smart_str_appendc(&out, open[1]);
			p = open + 2;
			continue;
		}
		const char *close = open + 1;
		while (close < end && structured_placeholder_char(*close)) {
			close++;
		}
		if (close == end || *close != '}' || close == open + 1) {
			smart_str_appendl(&out, p, open + 1 - p);
			p = open + 1;
			continue;
		}
		smart_str_appendl(&out, p, open - p);
		zval *value = zend_symtable_str_find(context, open + 1, close - open - 1);
		size_t mark = out.s ? ZSTR_LEN(out.s) : 0;
		structured_format_result status = value ? structured_format_value(&out, value, 0) : FORMAT_DISCARD;
		if (status == FORMAT_ABORT) {
			smart_str_free(&out);
			return NULL;
		}
		if (status == FORMAT_DISCARD) {
			if (out.s) {
				ZSTR_LEN(out.s) = mark;
			}
			smart_str_appendl(&out, open, close + 1 - open);
		}
		p = close + 1;
	}
	smart_str_appendl(&out, p, end - p);
	return smart_str_extract(&out);
}

/* The message is rendered on first read: an undefined message slot means "not rendered yet". */
static void structured_invalidate(zend_object *object)
{
	zval *slot = OBJ_PROP_NUM(object, ZEND_EXCEPTION_MESSAGE_OFF);
	zval_ptr_dtor(slot);
	ZVAL_UNDEF(slot);
}

static zend_result structured_render(zend_object *object)
{
	zval template;
	zend_function *fn = zend_hash_find_ptr(&object->ce->function_table, ZSTR_KNOWN(ZEND_STR_TEMPLATE));
	if (fn) {
		zend_call_known_instance_method_with_0_params(fn, object, &template);
		if (EG(exception)) {
			zval_ptr_dtor(&template);
			return FAILURE;
		}
		if (Z_TYPE(template) != IS_STRING) {
			zend_type_error("%s::template(): Return value must be of type string, %s returned",
				ZSTR_VAL(object->ce->name), zend_zval_value_name(&template));
			zval_ptr_dtor(&template);
			return FAILURE;
		}
	} else {
		ZVAL_STR(&template, structured_prefix(object));
	}

	zval *context = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CONTEXT));
	ZVAL_DEREF(context);
	zend_string *message = structured_interpolate(Z_STR(template), Z_ARRVAL_P(context));
	zval_ptr_dtor(&template);
	if (!message) {
		return FAILURE;
	}

	zval *slot = OBJ_PROP_NUM(object, ZEND_EXCEPTION_MESSAGE_OFF);
	zval_ptr_dtor(slot);
	ZVAL_STR(slot, message);
	return SUCCESS;
}

static zend_result structured_ensure_rendered(zend_object *object)
{
	zval *slot = OBJ_PROP_NUM(object, ZEND_EXCEPTION_MESSAGE_OFF);
	if (EXPECTED(!Z_ISUNDEF_P(slot))) {
		return SUCCESS;
	}
	/* Unset by its own template(): stays unset. */
	if (structured_is_active(object)) {
		return SUCCESS;
	}
	/* While rendering, the message reads "" (as during construction); writes are overwritten by the result. */
	ZVAL_EMPTY_STRING(slot);
	structured_enter(object);
	zend_result result = structured_render(object);
	structured_leave(object);
	if (result == FAILURE) {
		structured_invalidate(object);
	}
	return result;
}

/* A sole array argument (positional, or named "context") is the context. */
static void structured_build_context(zval *context, zval *args, uint32_t argc, HashTable *named)
{
	uint32_t num_named = named ? zend_hash_num_elements(named) : 0;
	if (argc + num_named == 1) {
		zval *sole = argc ? &args[0] : zend_hash_find(named, ZSTR_KNOWN(ZEND_STR_CONTEXT));
		if (sole) {
			ZVAL_DEREF(sole);
		}
		if (sole && Z_TYPE_P(sole) == IS_ARRAY) {
			ZVAL_COPY(context, sole);
			return;
		}
	}

	array_init_size(context, argc + num_named);
	for (uint32_t i = 0; i < argc; i++) {
		Z_TRY_ADDREF(args[i]);
		zend_hash_next_index_insert(Z_ARRVAL_P(context), &args[i]);
	}
	if (named) {
		zend_string *key;
		zval *value;
		ZEND_HASH_FOREACH_STR_KEY_VAL(named, key, value) {
			Z_TRY_ADDREF_P(value);
			zend_hash_update(Z_ARRVAL_P(context), key, value);
		} ZEND_HASH_FOREACH_END();
	}
}

static zend_result structured_bind(zend_object *object, zend_object *case_object, zend_object *previous, zval *args, uint32_t argc, HashTable *named)
{
	zend_class_entry *ce = object->ce;

	if (structured_has_cases(ce)) {
		if (!case_object || case_object->ce != ce || !structured_is_case(case_object)) {
			zend_string *given = !case_object ? ZSTR_INIT_LITERAL("null", false)
				: structured_is_case(case_object) ? structured_prefix(case_object)
				: zend_string_copy(case_object->ce->name);
			zend_argument_type_error(1, "must be a case of %s, %s given", ZSTR_VAL(ce->name), ZSTR_VAL(given));
			zend_string_release(given);
			return FAILURE;
		}
	} else if (case_object) {
		zend_argument_type_error(1, "must be null, %s has no cases", ZSTR_VAL(ce->name));
		return FAILURE;
	}

	zval context;
	structured_build_context(&context, args, argc, named);

	zval *slot = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CASE));
	zval_ptr_dtor(slot);
	if (case_object) {
		ZVAL_OBJ_COPY(slot, case_object);
	} else {
		ZVAL_NULL(slot);
	}

	slot = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CONTEXT));
	zval_ptr_dtor(slot);
	ZVAL_COPY_VALUE(slot, &context);

	slot = OBJ_PROP_NUM(object, ZEND_EXCEPTION_PREVIOUS_OFF);
	zval_ptr_dtor(slot);
	if (previous) {
		ZVAL_OBJ_COPY(slot, previous);
	} else {
		ZVAL_NULL(slot);
	}

	slot = OBJ_PROP_NUM(object, ZEND_EXCEPTION_CODE_OFF);
	zval_ptr_dtor(slot);
	if (case_object) {
		ZVAL_COPY(slot, OBJ_PROP_NUM(case_object, ZEND_EXCEPTION_CODE_OFF));
	} else {
		ZVAL_LONG(slot, 0);
	}

	return SUCCESS;
}

/* Binds case, previous and context, runs a declared constructor as a hook, then renders the message. */
static ZEND_NAMED_FUNCTION(zend_structured_exception_construct)
{
	zend_object *case_object = NULL, *previous = NULL;
	zval *args = NULL;
	uint32_t argc = 0;
	HashTable *named = NULL;

	ZEND_PARSE_PARAMETERS_START(0, -1)
		Z_PARAM_OPTIONAL
		Z_PARAM_OBJ_OF_CLASS_OR_NULL(case_object, zend_ce_structured_exception)
		Z_PARAM_OBJ_OF_CLASS_OR_NULL(previous, zend_ce_throwable)
		Z_PARAM_VARIADIC_WITH_NAMED(args, argc, named)
	ZEND_PARSE_PARAMETERS_END();

	/* Parsing stops at the first omitted optional argument, before the variadic. */
	if (ZEND_CALL_INFO(execute_data) & ZEND_CALL_HAS_EXTRA_NAMED_PARAMS) {
		named = execute_data->extra_named_params;
	}

	zend_object *object = Z_OBJ_P(ZEND_THIS);
	if (structured_bind(object, case_object, previous, args, argc, named) == FAILURE) {
		RETURN_THROWS();
	}

	zend_function *hook = zend_hash_str_find_ptr(&object->ce->function_table, ZEND_STRL(ZEND_CONSTRUCTOR_FUNC_NAME));
	if (hook && hook->type == ZEND_USER_FUNCTION) {
		uint32_t count = argc + 2;
		zval *params = safe_emalloc(count, sizeof(zval), 0);
		if (case_object) {
			ZVAL_OBJ(&params[0], case_object);
		} else {
			ZVAL_NULL(&params[0]);
		}
		if (previous) {
			ZVAL_OBJ(&params[1], previous);
		} else {
			ZVAL_NULL(&params[1]);
		}
		if (argc) {
			memcpy(&params[2], args, argc * sizeof(zval));
		}
		zval retval;
		zend_call_known_function(hook, object, object->ce, &retval, count, params, named);
		efree(params);
		zval_ptr_dtor(&retval);
		if (EG(exception)) {
			RETURN_THROWS();
		}
	}

	structured_invalidate(object);
}

/* A copy of a case is a Signal created at the call site; other copies keep their mode. */
static zend_object *structured_copy(zend_object *source, const zend_execute_data *caller)
{
	zend_class_entry *ce = source->ce;
	creating_signal = true;
	zend_object *copy = ce->create_object(ce);
	creating_signal = false;
	exception_copy_properties(source, copy, true);
	if (structured_is_case(source)) {
		zend_signal_enter(copy, caller);
	} else {
		copy->handlers = source->handlers;
	}
	return copy;
}

/* New keys replace existing ones. */
static void structured_merge_context(zend_object *object, zval *args, uint32_t argc, HashTable *named)
{
	if (!argc && !named) {
		return;
	}
	zval context;
	structured_build_context(&context, args, argc, named);
	zval *slot = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CONTEXT));
	HashTable *merged = zend_array_dup(Z_ARRVAL_P(slot));
	zend_hash_merge(merged, Z_ARRVAL(context), zval_add_ref, true);
	zval_ptr_dtor(&context);
	zval_ptr_dtor(slot);
	ZVAL_ARR(slot, merged);
}

static ZEND_NAMED_FUNCTION(zend_structured_exception_with_context)
{
	zval *args = NULL;
	uint32_t argc = 0;
	HashTable *named = NULL;

	ZEND_PARSE_PARAMETERS_START(0, -1)
		Z_PARAM_VARIADIC_WITH_NAMED(args, argc, named)
	ZEND_PARSE_PARAMETERS_END();

	zend_object *copy = structured_copy(Z_OBJ_P(ZEND_THIS), EX(prev_execute_data));
	structured_merge_context(copy, args, argc, named);
	structured_invalidate(copy);
	RETURN_OBJ(copy);
}

static ZEND_NAMED_FUNCTION(zend_structured_exception_with_previous)
{
	zend_object *previous;
	zval *args = NULL;
	uint32_t argc = 0;
	HashTable *named = NULL;

	ZEND_PARSE_PARAMETERS_START(1, -1)
		Z_PARAM_OBJ_OF_CLASS(previous, zend_ce_throwable)
		Z_PARAM_VARIADIC_WITH_NAMED(args, argc, named)
	ZEND_PARSE_PARAMETERS_END();

	zend_object *copy = structured_copy(Z_OBJ_P(ZEND_THIS), EX(prev_execute_data));
	zval *slot = OBJ_PROP_NUM(copy, ZEND_EXCEPTION_PREVIOUS_OFF);
	zval_ptr_dtor(slot);
	ZVAL_OBJ_COPY(slot, previous);
	structured_merge_context(copy, args, argc, named);
	structured_invalidate(copy);
	RETURN_OBJ(copy);
}

bool zend_class_decl_is_structured_exception(const zend_class_entry *ce)
{
	if (ce->ce_flags & (ZEND_ACC_INTERFACE|ZEND_ACC_TRAIT|ZEND_ACC_ENUM)) {
		return false;
	}
	for (uint32_t i = 0; i < ce->num_interfaces; i++) {
		if (zend_string_equals_literal(ce->interface_names[i].lc_name, "structuredexception")) {
			return true;
		}
	}
	return false;
}

void zend_structured_exception_register_props(zend_class_entry *ce)
{
	const uint32_t flags = ZEND_ACC_PUBLIC|ZEND_ACC_PRIVATE_SET|ZEND_ACC_FINAL;
	zval default_value;

	ZVAL_NULL(&default_value);
	zend_string *type_name = zend_new_interned_string(ZSTR_INIT_LITERAL("StructuredException", false));
	zend_declare_typed_property(ce, ZSTR_KNOWN(ZEND_STR_CASE), &default_value, flags, NULL,
		(zend_type) ZEND_TYPE_INIT_CLASS(type_name, 1, 0));

	ZVAL_EMPTY_ARRAY(&default_value);
	zend_declare_typed_property(ce, ZSTR_KNOWN(ZEND_STR_CONTEXT), &default_value, flags, NULL,
		(zend_type) ZEND_TYPE_INIT_MASK(MAY_BE_ARRAY));
}

static zend_internal_function *structured_method(zend_class_entry *ce, const char *lcname, size_t len, zif_handler handler)
{
	const zend_function *proto = zend_hash_str_find_ptr(&zend_ce_structured_exception->function_table, lcname, len);
	ZEND_ASSERT(proto);

	zend_internal_function *zif = zend_arena_calloc(&CG(arena), 1, sizeof(zend_internal_function));
	zif->type = ZEND_INTERNAL_FUNCTION;
	zif->fn_flags = (proto->common.fn_flags & ~ZEND_ACC_ABSTRACT) | ZEND_ACC_ARENA_ALLOCATED;
	zif->function_name = proto->common.function_name;
	zif->num_args = proto->common.num_args;
	zif->required_num_args = proto->common.required_num_args;
	zif->arg_info = proto->common.arg_info;
	zif->handler = handler;
	zif->module = EG(current_module);
	zif->scope = ce;
	zif->T = ZEND_OBSERVER_ENABLED;
	if (EG(active)) {
		ZEND_MAP_PTR_INIT(zif->run_time_cache, zend_arena_calloc(&CG(arena), 1, zend_internal_run_time_cache_reserved_size()));
	} else {
#ifdef ZTS
		ZEND_MAP_PTR_NEW_STATIC(zif->run_time_cache);
#else
		ZEND_MAP_PTR_INIT(zif->run_time_cache, NULL);
#endif
	}
	return zif;
}

static void structured_add_method(zend_class_entry *ce, const char *lcname, size_t len, zif_handler handler)
{
	zend_internal_function *zif = structured_method(ce, lcname, len, handler);
	if (!zend_hash_str_add_ptr(&ce->function_table, lcname, len, zif)) {
		zend_error_noreturn(E_COMPILE_ERROR, "Cannot redeclare %s::%s()", ZSTR_VAL(ce->name), ZSTR_VAL(zif->function_name));
	}
}

void zend_structured_exception_register_funcs(zend_class_entry *ce)
{
	structured_add_method(ce, ZEND_STRL("withcontext"), zend_structured_exception_with_context);
	structured_add_method(ce, ZEND_STRL("withprevious"), zend_structured_exception_with_previous);
	if (!zend_hash_str_exists(&ce->function_table, ZEND_STRL(ZEND_CONSTRUCTOR_FUNC_NAME))) {
		structured_add_method(ce, ZEND_STRL(ZEND_CONSTRUCTOR_FUNC_NAME), zend_structured_exception_construct);
		ce->constructor = zend_hash_str_find_ptr(&ce->function_table, ZEND_STRL(ZEND_CONSTRUCTOR_FUNC_NAME));
		ce->constructor->common.fn_flags |= ZEND_ACC_CTOR;
	}
}

static void zend_implement_structured_exception(zend_class_entry *interface, zend_class_entry *ce)
{
	if (ce->ce_flags & ZEND_ACC_INTERFACE) {
		return;
	}
	if (!instanceof_function(ce, zend_ce_exception)) {
		zend_error_noreturn(E_ERROR, "Class %s cannot implement interface StructuredException, extend Exception instead",
			ZSTR_VAL(ce->name));
	}
	const zend_function *with_context = zend_hash_str_find_ptr(&ce->function_table, ZEND_STRL("withcontext"));
	if (!with_context || with_context->type != ZEND_INTERNAL_FUNCTION
	 || with_context->internal_function.handler != zend_structured_exception_with_context) {
		zend_error_noreturn(E_ERROR, "Class %s must implement interface StructuredException directly",
			ZSTR_VAL(ce->name));
	}

	ce->default_object_handlers = &structured_exception_handlers;

	zend_function *hook = zend_hash_str_find_ptr(&ce->function_table, ZEND_STRL(ZEND_CONSTRUCTOR_FUNC_NAME));
	if (hook && hook->type == ZEND_USER_FUNCTION) {
		zend_internal_function *zif = structured_method(ce, ZEND_STRL(ZEND_CONSTRUCTOR_FUNC_NAME), zend_structured_exception_construct);
		zif->fn_flags |= ZEND_ACC_CTOR;
		ce->constructor = (zend_function *) zif;
	}
}

ZEND_API zend_result zend_structured_case_new(zval *result, zend_class_entry *ce, zend_string *case_name, zval *backing_value)
{
	if (backing_value && Z_TYPE_P(backing_value) != ce->enum_backing_type) {
		zend_type_error("Case %s::%s must be backed by %s, %s given",
			ZSTR_VAL(ce->name), ZSTR_VAL(case_name),
			zend_get_type_by_const(ce->enum_backing_type), zend_zval_type_name(backing_value));
		return FAILURE;
	}

	creating_signal = true;
	zend_object *object = ce->create_object(ce);
	creating_signal = false;

	zval *slot = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CASE));
	ZVAL_OBJ_COPY(slot, object);
	if (backing_value) {
		ZVAL_COPY(OBJ_PROP_NUM(object, ZEND_EXCEPTION_CODE_OFF), backing_value);
	}
	structured_invalidate(object);
	object->handlers = &zend_structured_case_handlers;

	ZVAL_OBJ(result, object);
	return SUCCESS;
}

ZEND_API bool zend_structured_exception_is_case(zend_object *exception, zend_class_entry *ce, zend_string *case_name)
{
	if (exception->ce != ce || !instanceof_function(ce, zend_ce_structured_exception)) {
		return false;
	}
	const zend_class_constant *c = zend_hash_find_ptr(CE_CONSTANTS_TABLE(ce), case_name);
	if (!c || !(ZEND_CLASS_CONST_FLAGS(c) & ZEND_CLASS_CONST_IS_CASE) || Z_TYPE(c->value) != IS_OBJECT) {
		return false;
	}
	return structured_case_of(exception) == Z_OBJ(c->value);
}

static zend_always_inline bool structured_reads_message(zend_object *object, zend_string *name)
{
	return zend_string_equals(name, ZSTR_KNOWN(ZEND_STR_MESSAGE))
		&& structured_ensure_rendered(object) == FAILURE;
}

static zval *structured_read_property(zend_object *object, zend_string *name, int type, void **cache_slot, zval *rv)
{
	if (structured_reads_message(object, name)) {
		return &EG(uninitialized_zval);
	}
	return zend_std_read_property(object, name, type, cache_slot, rv);
}

static zval *structured_signal_read_property(zend_object *object, zend_string *name, int type, void **cache_slot, zval *rv)
{
	if (structured_reads_message(object, name)) {
		return &EG(uninitialized_zval);
	}
	return signal_read_property(object, name, type, cache_slot, rv);
}

static int structured_has_property(zend_object *object, zend_string *name, int check_empty, void **cache_slot)
{
	if (structured_reads_message(object, name)) {
		return 0;
	}
	return zend_std_has_property(object, name, check_empty, cache_slot);
}

static HashTable *structured_get_properties_for(zend_object *object, zend_prop_purpose purpose)
{
	structured_ensure_rendered(object);
	return zend_std_get_properties_for(object, purpose);
}

static zval *structured_write_property(zend_object *object, zend_string *name, zval *value, void **cache_slot)
{
	return zend_std_write_property(object, name, value, NULL);
}

static zval *structured_get_property_ptr_ptr(zend_object *object, zend_string *name, int type, void **cache_slot)
{
	if (structured_reads_message(object, name)) {
		return &EG(error_zval);
	}
	return zend_std_get_property_ptr_ptr(object, name, type, NULL);
}

static void structured_unset_property(zend_object *object, zend_string *name, void **cache_slot)
{
	zend_std_unset_property(object, name, NULL);
}

static zval *structured_signal_write_property(zend_object *object, zend_string *name, zval *value, void **cache_slot)
{
	return signal_write_property(object, name, value, NULL);
}

static zval *structured_signal_get_property_ptr_ptr(zend_object *object, zend_string *name, int type, void **cache_slot)
{
	if (structured_reads_message(object, name)) {
		return &EG(error_zval);
	}
	return signal_get_property_ptr_ptr(object, name, type, NULL);
}

static ZEND_COLD void structured_case_immutable(zend_object *object)
{
	zend_string *prefix = structured_prefix(object);
	zend_throw_error(NULL, "Cannot modify structured exception case %s", ZSTR_VAL(prefix));
	zend_string_release(prefix);
}

static zval *structured_case_read_property(zend_object *object, zend_string *name, int type, void **cache_slot, zval *rv)
{
	if (zend_string_equals(name, ZSTR_KNOWN(ZEND_STR_NAME))
	 && !zend_hash_exists(&object->ce->properties_info, name)) {
		zend_string *case_name = structured_case_name(object);
		if (case_name) {
			ZVAL_STR_COPY(rv, case_name);
			return rv;
		}
	}
	return structured_signal_read_property(object, name, type, cache_slot, rv);
}

static zval *structured_case_write_property(zend_object *object, zend_string *name, zval *value, void **cache_slot)
{
	structured_case_immutable(object);
	return &EG(error_zval);
}

static zval *structured_case_get_property_ptr_ptr(zend_object *object, zend_string *name, int type, void **cache_slot)
{
	return NULL;
}

static void structured_case_unset_property(zend_object *object, zend_string *name, void **cache_slot)
{
	structured_case_immutable(object);
}
/* }}} */

static void try_return_free(zend_object *object)
{
	zend_try_return *bubble = (zend_try_return *) ((char *) object - offsetof(zend_try_return, std));
	zval_ptr_dtor(&bubble->value);
	zend_object_std_dtor(object);
}

/* Inline try conversion: a new Signal with previous = failure, created without a constructor.
 * Without ce, the as-type is the failure's class (and, if structured, its case and context). */
ZEND_API zend_object *zend_exception_convert(zend_object *failure, zend_class_entry *ce, zend_string *case_name, const zend_execute_data *frame)
{
	bool unmapped = !ce;
	zend_object *case_object = NULL;

	if (unmapped) {
		ce = failure->ce;
		if (!instanceof_function(ce, zend_ce_exception)) {
			zend_throw_error(NULL, "Cannot return %s as a signal; map it to an Exception class", ZSTR_VAL(ce->name));
			return NULL;
		}
		if (instanceof_function(ce, zend_ce_structured_exception)) {
			case_object = structured_case_of(failure);
		}
	} else {
		if (!instanceof_function(ce, zend_ce_exception)) {
			zend_throw_error(NULL, "Cannot convert to %s, which is not an Exception class", ZSTR_VAL(ce->name));
			return NULL;
		}
		if (case_name) {
			zval *value = zend_get_class_constant_ex(ce->name, case_name, ce, 0);
			if (!value) {
				return NULL;
			}
			if (Z_TYPE_P(value) != IS_OBJECT || !structured_is_case(Z_OBJ_P(value))) {
				zend_throw_error(NULL, "%s::%s is not a structured exception case", ZSTR_VAL(ce->name), ZSTR_VAL(case_name));
				return NULL;
			}
			case_object = Z_OBJ_P(value);
		} else if (instanceof_function(ce, zend_ce_structured_exception) && structured_has_cases(ce)) {
			zend_throw_error(NULL, "Cannot convert to structured exception %s without a case", ZSTR_VAL(ce->name));
			return NULL;
		}
	}

	zval result;
	creating_signal = true;
	zend_result status = object_init_ex(&result, ce);
	creating_signal = false;
	if (status == FAILURE) {
		return NULL;
	}
	zend_object *object = Z_OBJ(result);

	zval *slot = OBJ_PROP_NUM(object, ZEND_EXCEPTION_PREVIOUS_OFF);
	zval_ptr_dtor(slot);
	ZVAL_OBJ_COPY(slot, failure);

	if (instanceof_function(ce, zend_ce_structured_exception)) {
		slot = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CASE));
		zval_ptr_dtor(slot);
		if (case_object) {
			ZVAL_OBJ_COPY(slot, case_object);
			ZVAL_COPY(OBJ_PROP_NUM(object, ZEND_EXCEPTION_CODE_OFF), OBJ_PROP_NUM(case_object, ZEND_EXCEPTION_CODE_OFF));
		} else {
			ZVAL_NULL(slot);
		}
		if (unmapped) {
			slot = structured_prop(object, ZSTR_KNOWN(ZEND_STR_CONTEXT));
			zval_ptr_dtor(slot);
			ZVAL_COPY(slot, structured_prop(failure, ZSTR_KNOWN(ZEND_STR_CONTEXT)));
		}
		structured_invalidate(object);
	} else {
		if (instanceof_function(failure->ce, zend_ce_structured_exception)
		 && structured_ensure_rendered(failure) == FAILURE) {
			OBJ_RELEASE(object);
			return NULL;
		}
		slot = OBJ_PROP_NUM(object, ZEND_EXCEPTION_MESSAGE_OFF);
		zval_ptr_dtor(slot);
		ZVAL_COPY(slot, OBJ_PROP_NUM(failure, ZEND_EXCEPTION_MESSAGE_OFF));
	}

	zend_signal_enter(object, frame);
	return object;
}

static void zend_init_exception_class_entry(zend_class_entry *ce) {
	ce->create_object = zend_default_exception_new;
	ce->default_object_handlers = &default_exception_handlers;
}

void zend_register_default_exception(void) /* {{{ */
{
	zend_ce_throwable = register_class_Throwable(zend_ce_stringable);
	zend_ce_throwable->interface_gets_implemented = zend_implement_throwable;

	memcpy(&default_exception_handlers, &std_object_handlers, sizeof(zend_object_handlers));
	default_exception_handlers.clone_obj = NULL;

	memcpy(&zend_signal_exception_handlers, &default_exception_handlers, sizeof(zend_object_handlers));
	zend_signal_exception_handlers.read_property = signal_read_property;
	zend_signal_exception_handlers.write_property = signal_write_property;
	zend_signal_exception_handlers.get_property_ptr_ptr = signal_get_property_ptr_ptr;
	zend_signal_exception_handlers.get_method = signal_get_method;
	zend_signal_exception_handlers.do_operation = signal_do_operation;
	zend_signal_exception_handlers.read_dimension = signal_read_dimension;
	zend_signal_exception_handlers.write_dimension = signal_write_dimension;
	zend_signal_exception_handlers.has_dimension = signal_has_dimension;
	zend_signal_exception_handlers.unset_dimension = signal_unset_dimension;
	zend_signal_exception_handlers.cast_object = signal_cast_object;

	zend_ce_signal_origin = register_class_SignalOrigin();

	zend_ce_structured_exception = register_class_StructuredException(zend_ce_throwable);
	zend_ce_structured_exception->interface_gets_implemented = zend_implement_structured_exception;

	memcpy(&structured_exception_handlers, &default_exception_handlers, sizeof(zend_object_handlers));
	structured_exception_handlers.read_property = structured_read_property;
	structured_exception_handlers.get_properties_for = structured_get_properties_for;
	structured_exception_handlers.has_property = structured_has_property;
	structured_exception_handlers.write_property = structured_write_property;
	structured_exception_handlers.get_property_ptr_ptr = structured_get_property_ptr_ptr;
	structured_exception_handlers.unset_property = structured_unset_property;

	memcpy(&zend_structured_signal_handlers, &zend_signal_exception_handlers, sizeof(zend_object_handlers));
	zend_structured_signal_handlers.read_property = structured_signal_read_property;
	zend_structured_signal_handlers.get_properties_for = structured_get_properties_for;
	zend_structured_signal_handlers.has_property = structured_has_property;
	zend_structured_signal_handlers.write_property = structured_signal_write_property;
	zend_structured_signal_handlers.get_property_ptr_ptr = structured_signal_get_property_ptr_ptr;
	zend_structured_signal_handlers.unset_property = structured_unset_property;

	memcpy(&zend_structured_case_handlers, &zend_signal_exception_handlers, sizeof(zend_object_handlers));
	zend_structured_case_handlers.read_property = structured_case_read_property;
	zend_structured_case_handlers.get_properties_for = structured_get_properties_for;
	zend_structured_case_handlers.has_property = structured_has_property;
	zend_structured_case_handlers.write_property = structured_case_write_property;
	zend_structured_case_handlers.get_property_ptr_ptr = structured_case_get_property_ptr_ptr;
	zend_structured_case_handlers.unset_property = structured_case_unset_property;

	zend_ce_exception = register_class_Exception(zend_ce_throwable);
	zend_init_exception_class_entry(zend_ce_exception);

	zend_ce_error_exception = register_class_ErrorException(zend_ce_exception);
	zend_init_exception_class_entry(zend_ce_error_exception);

	zend_ce_error = register_class_Error(zend_ce_throwable);
	zend_init_exception_class_entry(zend_ce_error);

	zend_ce_compile_error = register_class_CompileError(zend_ce_error);
	zend_init_exception_class_entry(zend_ce_compile_error);

	zend_ce_parse_error = register_class_ParseError(zend_ce_compile_error);
	zend_init_exception_class_entry(zend_ce_parse_error);

	zend_ce_type_error = register_class_TypeError(zend_ce_error);
	zend_init_exception_class_entry(zend_ce_type_error);

	zend_ce_argument_count_error = register_class_ArgumentCountError(zend_ce_type_error);
	zend_init_exception_class_entry(zend_ce_argument_count_error);

	zend_ce_value_error = register_class_ValueError(zend_ce_error);
	zend_init_exception_class_entry(zend_ce_value_error);

	zend_ce_arithmetic_error = register_class_ArithmeticError(zend_ce_error);
	zend_init_exception_class_entry(zend_ce_arithmetic_error);

	zend_ce_division_by_zero_error = register_class_DivisionByZeroError(zend_ce_arithmetic_error);
	zend_init_exception_class_entry(zend_ce_division_by_zero_error);

	zend_ce_unhandled_match_error = register_class_UnhandledMatchError(zend_ce_error);
	zend_init_exception_class_entry(zend_ce_unhandled_match_error);

	zend_ce_request_parse_body_exception = register_class_RequestParseBodyException(zend_ce_exception);
	zend_init_exception_class_entry(zend_ce_request_parse_body_exception);

	INIT_CLASS_ENTRY(zend_ce_unwind_exit, "UnwindExit", NULL);

	INIT_CLASS_ENTRY(zend_ce_graceful_exit, "GracefulExit", NULL);

	INIT_CLASS_ENTRY(zend_ce_try_return, "TryReturn", NULL);
	memcpy(&try_return_handlers, &std_object_handlers, sizeof(zend_object_handlers));
	try_return_handlers.offset = offsetof(zend_try_return, std);
	try_return_handlers.free_obj = try_return_free;
}
/* }}} */

static zend_object *zend_throw_exception_zstr(zend_class_entry *exception_ce, zend_string *message, zend_long code) /* {{{ */
{
	zval ex, tmp;

	if (!exception_ce) {
		exception_ce = zend_ce_exception;
	}

	ZEND_ASSERT(instanceof_function(exception_ce, zend_ce_throwable)
		&& "Exceptions must implement Throwable");

	object_init_ex(&ex, exception_ce);

	if (message) {
		ZVAL_STR(&tmp, message);
		zend_update_property_ex(exception_ce, Z_OBJ(ex), ZSTR_KNOWN(ZEND_STR_MESSAGE), &tmp);
	}
	if (code) {
		ZVAL_LONG(&tmp, code);
		zend_update_property_ex(exception_ce, Z_OBJ(ex), ZSTR_KNOWN(ZEND_STR_CODE), &tmp);
	}

	zend_throw_exception_internal(Z_OBJ(ex));

	return Z_OBJ(ex);
}
/* }}} */

ZEND_API ZEND_COLD zend_object *zend_throw_exception(zend_class_entry *exception_ce, const char *message, zend_long code) /* {{{ */
{
	zend_string *msg_str = message ? zend_string_init(message, strlen(message), 0) : NULL;
	zend_object *ex = zend_throw_exception_zstr(exception_ce, msg_str, code);
	if (msg_str) {
		zend_string_release(msg_str);
	}
	return ex;
}
/* }}} */

ZEND_API ZEND_COLD zend_object *zend_throw_exception_ex(zend_class_entry *exception_ce, zend_long code, const char *format, ...) /* {{{ */
{
	va_list arg;
	zend_object *obj;

	va_start(arg, format);
	zend_string *msg_str = zend_vstrpprintf(0, format, arg);
	va_end(arg);
	obj = zend_throw_exception_zstr(exception_ce, msg_str, code);
	zend_string_release(msg_str);
	return obj;
}
/* }}} */

ZEND_API ZEND_COLD zend_object *zend_throw_error_exception(zend_class_entry *exception_ce, zend_string *message, zend_long code, int severity) /* {{{ */
{
	zend_object *obj = zend_throw_exception_zstr(exception_ce, message, code);
	if (exception_ce && instanceof_function(exception_ce, zend_ce_error_exception)) {
		zval tmp;
		ZVAL_LONG(&tmp, severity);
		zend_update_property_ex(zend_ce_error_exception, obj, ZSTR_KNOWN(ZEND_STR_SEVERITY), &tmp);
	}
	return obj;
}
/* }}} */

static void zend_error_va(int type, zend_string *file, uint32_t lineno, const char *format, ...) /* {{{ */
{
	va_list args;
	va_start(args, format);
	zend_string *message = zend_vstrpprintf(0, format, args);
	zend_observer_error_notify(type, file, lineno, message);
	zend_error_cb(type, file, lineno, message);
	zend_string_release(message);
	va_end(args);
}
/* }}} */

/* This function doesn't return if it uses E_ERROR */
ZEND_API ZEND_COLD zend_result zend_exception_error(zend_object *ex, int severity) /* {{{ */
{
	zval exception, rv;
	zend_class_entry *ce_exception;
	zend_result result = FAILURE;

	ZVAL_OBJ(&exception, ex);
	ce_exception = ex->ce;
	EG(exception) = NULL;

	zval_ptr_dtor(&EG(last_fatal_error_backtrace));
	ZVAL_UNDEF(&EG(last_fatal_error_backtrace));

	if (ce_exception == zend_ce_parse_error || ce_exception == zend_ce_compile_error) {
		zend_string *message = zval_get_string(GET_PROPERTY(&exception, ZEND_STR_MESSAGE));
		zend_string *file = zval_get_string(GET_PROPERTY_SILENT(&exception, ZEND_STR_FILE));
		zend_long line = zval_get_long(GET_PROPERTY_SILENT(&exception, ZEND_STR_LINE));
		int type = (ce_exception == zend_ce_parse_error ? E_PARSE : E_COMPILE_ERROR) | E_DONT_BAIL;

		zend_observer_error_notify(type, file, line, message);
		zend_error_cb(type, file, line, message);

		zend_string_release_ex(file, 0);
		zend_string_release_ex(message, 0);
	} else if (instanceof_function(ce_exception, zend_ce_throwable)) {
		zval tmp;
		zend_string *str, *file = NULL;
		zend_long line = 0;

		zend_call_known_instance_method_with_0_params(ex->ce->__tostring, ex, &tmp);
		if (!EG(exception)) {
			if (UNEXPECTED(Z_ISREF(tmp))) {
				zend_unwrap_reference(&tmp);
			}
			if (Z_TYPE(tmp) != IS_STRING) {
				zend_error(E_WARNING, "%pS::__toString() must return a string", ce_exception->name);
			} else {
				zend_update_property_ex(i_get_exception_base(ex), ex, ZSTR_KNOWN(ZEND_STR_STRING), &tmp);
			}
		}
		zval_ptr_dtor(&tmp);

		if (EG(exception)) {
			zval zv;

			ZVAL_OBJ(&zv, EG(exception));
			/* do the best we can to inform about the inner exception */
			if (instanceof_function(ce_exception, zend_ce_exception) || instanceof_function(ce_exception, zend_ce_error)) {
				file = zval_get_string(GET_PROPERTY_SILENT(&zv, ZEND_STR_FILE));
				line = zval_get_long(GET_PROPERTY_SILENT(&zv, ZEND_STR_LINE));
			}

			zend_error_va(E_WARNING, (file && ZSTR_LEN(file) > 0) ? file : NULL, line,
				"Uncaught %pS in exception handling during call to %pS::__toString()",
				Z_OBJCE(zv)->name, ce_exception->name);

			if (file) {
				zend_string_release_ex(file, 0);
			}
		}

		str = zval_get_string(GET_PROPERTY_SILENT(&exception, ZEND_STR_STRING));
		file = zval_get_string(GET_PROPERTY_SILENT(&exception, ZEND_STR_FILE));
		line = zval_get_long(GET_PROPERTY_SILENT(&exception, ZEND_STR_LINE));

		zend_error_va(severity | E_DONT_BAIL,
			(file && ZSTR_LEN(file) > 0) ? file : NULL, line,
			"%s %pS\n  thrown",
			exception_signal_origin(ex) ? "Unhandled signal" : "Uncaught", str);

		zend_string_release_ex(str, 0);
		zend_string_release_ex(file, 0);
	} else if (ce_exception == &zend_ce_unwind_exit || ce_exception == &zend_ce_graceful_exit) {
		/* We successfully unwound, nothing more to do.
		 * We still return FAILURE in this case, as further execution should still be aborted. */
	} else {
		zend_error(severity, "Uncaught exception %pS", ce_exception->name);
	}

	OBJ_RELEASE(ex);
	return result;
}
/* }}} */

ZEND_NORETURN void zend_exception_uncaught_error(const char *format, ...) {
	va_list va;
	va_start(va, format);
	zend_string *prefix = zend_vstrpprintf(0, format, va);
	va_end(va);

	ZEND_ASSERT(EG(exception));
	zval exception_zv;
	ZVAL_OBJ_COPY(&exception_zv, EG(exception));
	zend_clear_exception();

	zend_string *exception_str = zval_get_string(&exception_zv);
	zend_error_noreturn(E_ERROR,
		"%pS: Uncaught %pS", prefix, exception_str);
}

ZEND_API ZEND_COLD void zend_throw_exception_object(zval *exception) /* {{{ */
{
	if (exception == NULL || Z_TYPE_P(exception) != IS_OBJECT) {
		zend_error_noreturn(E_CORE_ERROR, "Need to supply an object when throwing an exception");
	}

	zend_class_entry *exception_ce = Z_OBJCE_P(exception);

	if (!exception_ce || !instanceof_function(exception_ce, zend_ce_throwable)) {
		zend_throw_error(NULL, "Cannot throw objects that do not implement Throwable");
		zval_ptr_dtor(exception);
		return;
	}

	zend_throw_exception_internal(Z_OBJ_P(exception));
}
/* }}} */

ZEND_API ZEND_COLD zend_object *zend_create_unwind_exit(void)
{
	return zend_objects_new(&zend_ce_unwind_exit);
}

ZEND_API ZEND_COLD zend_object *zend_create_graceful_exit(void)
{
	return zend_objects_new(&zend_ce_graceful_exit);
}

ZEND_API ZEND_COLD void zend_throw_unwind_exit(void)
{
	ZEND_ASSERT(!EG(exception));
	EG(exception) = zend_create_unwind_exit();
	EG(opline_before_exception) = EG(current_execute_data)->opline;
	EG(current_execute_data)->opline = EG(exception_op);
}

ZEND_API ZEND_COLD void zend_throw_graceful_exit(void)
{
	ZEND_ASSERT(!EG(exception));
	EG(exception) = zend_create_graceful_exit();
	EG(opline_before_exception) = EG(current_execute_data)->opline;
	EG(current_execute_data)->opline = EG(exception_op);
}

ZEND_API bool zend_is_unwind_exit(const zend_object *ex)
{
	return ex->ce == &zend_ce_unwind_exit;
}

ZEND_API bool zend_is_graceful_exit(const zend_object *ex)
{
	return ex->ce == &zend_ce_graceful_exit;
}

ZEND_API bool zend_is_try_return(const zend_object *ex)
{
	return ex->ce == &zend_ce_try_return;
}

/* Takes ownership of value. */
ZEND_API ZEND_COLD void zend_throw_try_return(zval *value)
{
	ZEND_ASSERT(!EG(exception));
	zend_try_return *bubble = zend_object_alloc(sizeof(zend_try_return), &zend_ce_try_return);
	zend_object_std_init(&bubble->std, &zend_ce_try_return);
	bubble->std.handlers = &try_return_handlers;
	ZVAL_COPY_VALUE(&bubble->value, value);
	bubble->frame = EG(current_execute_data);

	EG(exception) = &bubble->std;
	EG(opline_before_exception) = EG(current_execute_data)->opline;
	EG(current_execute_data)->opline = EG(exception_op);
}

/* The value to return when ex is a bubble started in frame. */
ZEND_API zval *zend_try_return_value(zend_object *ex, const zend_execute_data *frame)
{
	if (!ex || !zend_is_try_return(ex)) {
		return NULL;
	}
	zend_try_return *bubble = (zend_try_return *) ((char *) ex - offsetof(zend_try_return, std));
	return bubble->frame == frame ? &bubble->value : NULL;
}
