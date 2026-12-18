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
   |          Zeev Suraski <zeev@php.net>                                 |
   |          Dmitry Stogov <dmitry@php.net>                              |
   +----------------------------------------------------------------------+
*/

#include <stdio.h>
#include <signal.h>

#include "zend.h"
#include "zend_compile.h"
#include "zend_execute.h"
#include "zend_API.h"
#include "zend_stack.h"
#include "zend_constants.h"
#include "zend_extensions.h"
#include "zend_exceptions.h"
#include "zend_closures.h"
#include "zend_generators.h"
#include "zend_vm.h"
#include "zend_float.h"
#include "zend_fibers.h"
#include "zend_weakrefs.h"
#include "zend_inheritance.h"
#include "zend_observer.h"
#include "zend_call_stack.h"
#include "zend_frameless_function.h"
#include "zend_partial.h"
#ifdef HAVE_SYS_TIME_H
#include <sys/time.h>
#endif
#ifdef HAVE_UNISTD_H
#include <unistd.h>
#endif
#ifdef ZEND_MAX_EXECUTION_TIMERS
#include <sys/syscall.h>
#endif

ZEND_API void (*zend_execute_ex)(zend_execute_data *execute_data);
ZEND_API void (*zend_execute_internal)(zend_execute_data *execute_data, zval *return_value);
ZEND_API zend_class_entry *(*zend_autoload)(zend_string *name, zend_string *lc_name);

#ifdef ZEND_WIN32
ZEND_TLS HANDLE tq_timer = NULL;
#endif

#if 0&&ZEND_DEBUG
static void (*original_sigsegv_handler)(int);
static void zend_handle_sigsegv(void) /* {{{ */
{
	fflush(stdout);
	fflush(stderr);
	if (original_sigsegv_handler == zend_handle_sigsegv) {
		signal(SIGSEGV, original_sigsegv_handler);
	} else {
		signal(SIGSEGV, SIG_DFL);
	}
	{

		fprintf(stderr, "SIGSEGV caught on opcode %d on opline %d of %s() at %s:%d\n\n",
				active_opline->opcode,
				active_opline-EG(active_op_array)->opcodes,
				get_active_function_name(),
				zend_get_executed_filename(),
				zend_get_executed_lineno());
/* See http://support.microsoft.com/kb/190351 */
#ifdef ZEND_WIN32
		fflush(stderr);
#endif
	}
	if (original_sigsegv_handler!=zend_handle_sigsegv) {
		original_sigsegv_handler(dummy);
	}
}
/* }}} */
#endif

static void zend_extension_activator(const zend_extension *extension) /* {{{ */
{
	if (extension->activate) {
		extension->activate();
	}
}
/* }}} */

static void zend_extension_deactivator(const zend_extension *extension) /* {{{ */
{
	if (extension->deactivate) {
		extension->deactivate();
	}
}
/* }}} */

static int clean_non_persistent_constant_full(zval *zv) /* {{{ */
{
	zend_constant *c = Z_PTR_P(zv);
	return (ZEND_CONSTANT_FLAGS(c) & CONST_PERSISTENT) ? ZEND_HASH_APPLY_KEEP : ZEND_HASH_APPLY_REMOVE;
}
/* }}} */

static int clean_non_persistent_function_full(zval *zv) /* {{{ */
{
	const zend_function *function = Z_PTR_P(zv);
	return (function->type == ZEND_INTERNAL_FUNCTION) ? ZEND_HASH_APPLY_KEEP : ZEND_HASH_APPLY_REMOVE;
}
/* }}} */

static int clean_non_persistent_class_full(zval *zv) /* {{{ */
{
	const zend_class_entry *ce = Z_PTR_P(zv);
	return (ce->type == ZEND_INTERNAL_CLASS) ? ZEND_HASH_APPLY_KEEP : ZEND_HASH_APPLY_REMOVE;
}
/* }}} */

void init_executor(void) /* {{{ */
{
	zend_init_fpu();

	ZVAL_NULL(&EG(uninitialized_zval));
	ZVAL_ERROR(&EG(error_zval));
/* destroys stack frame, therefore makes core dumps worthless */
#if 0&&ZEND_DEBUG
	original_sigsegv_handler = signal(SIGSEGV, zend_handle_sigsegv);
#endif

	ZVAL_UNDEF(&EG(last_fatal_error_backtrace));

	EG(symtable_cache_ptr) = EG(symtable_cache);
	EG(symtable_cache_limit) = EG(symtable_cache) + SYMTABLE_CACHE_SIZE;
	EG(no_extensions) = 0;

	EG(function_table) = CG(function_table);
	EG(class_table) = CG(class_table);
	EG(module_registry) = NULL; /* PHP Modules (experimental): lazily allocated */
	EG(module_probe_misses) = NULL;
	EG(module_const_owners) = NULL;
	EG(module_resolved) = NULL;
	EG(module_pending_classes) = NULL;

	EG(error_handling) = EH_NORMAL;
	EG(flags) = EG_FLAGS_INITIAL;

	zend_vm_stack_init();

	zend_hash_init(&EG(symbol_table), 64, NULL, ZVAL_PTR_DTOR, 0);

	zend_llist_apply(&zend_extensions, (llist_apply_func_t) zend_extension_activator);

	zend_hash_init(&EG(included_files), 8, NULL, NULL, 0);
	zend_hash_init(&EG(autoload_current_classnames), 8, NULL, NULL, 0);

	EG(ticks_count) = 0;

	ZVAL_UNDEF(&EG(user_error_handler));
	ZVAL_UNDEF(&EG(user_exception_handler));

	EG(current_execute_data) = NULL;

	zend_stack_init(&EG(user_error_handlers_error_reporting), sizeof(int));
	zend_stack_init(&EG(user_error_handlers), sizeof(zval));
	zend_stack_init(&EG(user_exception_handlers), sizeof(zval));

	zend_objects_store_init(&EG(objects_store), 1024);
	zend_lazy_objects_init(&EG(lazy_objects_store));

	EG(full_tables_cleanup) = 0;
	atomic_init(&EG(vm_interrupt), false);
	atomic_init(&EG(timed_out), false);

	EG(exception) = NULL;

	EG(fake_scope) = NULL;
	EG(trampoline).common.function_name = NULL;

	EG(ht_iterators_count) = sizeof(EG(ht_iterators_slots)) / sizeof(HashTableIterator);
	EG(ht_iterators_used) = 0;
	EG(ht_iterators) = EG(ht_iterators_slots);
	memset(EG(ht_iterators), 0, sizeof(EG(ht_iterators_slots)));

	EG(persistent_constants_count) = EG(zend_constants)->nNumUsed;
	EG(persistent_functions_count) = EG(function_table)->nNumUsed;
	EG(persistent_classes_count)   = EG(class_table)->nNumUsed;

	EG(get_gc_buffer).start = EG(get_gc_buffer).end = EG(get_gc_buffer).cur = NULL;

	EG(record_errors) = false;
	memset(&EG(errors), 0, sizeof(EG(errors)));

	EG(filename_override) = NULL;
	EG(lineno_override) = -1;

	zend_max_execution_timer_init();
	zend_fiber_init();
	zend_weakrefs_init();

	zend_hash_init(&EG(callable_convert_cache), 8, NULL, ZVAL_PTR_DTOR, 0);
	zend_hash_init(&EG(partial_function_application_cache), 8, NULL, zend_partial_op_array_dtor, 0);
	zend_stack_init(&EG(lambda_cache), sizeof(zend_object *));

	EG(active) = 1;
}
/* }}} */

static int zval_call_destructor(zval *zv) /* {{{ */
{
	if (Z_TYPE_P(zv) == IS_INDIRECT) {
		zv = Z_INDIRECT_P(zv);
	}
	if (Z_TYPE_P(zv) == IS_OBJECT && Z_REFCOUNT_P(zv) == 1) {
		return ZEND_HASH_APPLY_REMOVE;
	} else {
		return ZEND_HASH_APPLY_KEEP;
	}
}
/* }}} */

static void zend_unclean_zval_ptr_dtor(zval *zv) /* {{{ */
{
	if (Z_TYPE_P(zv) == IS_INDIRECT) {
		zv = Z_INDIRECT_P(zv);
	}
	i_zval_ptr_dtor(zv);
}
/* }}} */

static ZEND_COLD void zend_throw_or_error(uint32_t fetch_type, zend_class_entry *exception_ce, const char *format, ...) /* {{{ */
{
	va_list va;
	char *message = NULL;

	va_start(va, format);
	zend_vspprintf(&message, 0, format, va);

	if (fetch_type & ZEND_FETCH_CLASS_EXCEPTION) {
		zend_throw_error(exception_ce, "%s", message);
	} else {
		zend_error_noreturn(E_ERROR, "%s", message);
	}

	efree(message);
	va_end(va);
}
/* }}} */

void shutdown_destructors(void) /* {{{ */
{
	if (CG(unclean_shutdown)) {
		EG(symbol_table).pDestructor = zend_unclean_zval_ptr_dtor;
	}
	zend_try {
		uint32_t symbols;
		do {
			symbols = zend_hash_num_elements(&EG(symbol_table));
			zend_hash_reverse_apply(&EG(symbol_table), (apply_func_t) zval_call_destructor);
		} while (symbols != zend_hash_num_elements(&EG(symbol_table)));
		zend_objects_store_call_destructors(&EG(objects_store));
	} zend_catch {
		/* if we couldn't destruct cleanly, mark all objects as destructed anyway */
		zend_objects_store_mark_destructed(&EG(objects_store));
	} zend_end_try();
}
/* }}} */

static void lambda_dtor(zend_object **closure_ptr)
{
	zend_object *closure = *closure_ptr;
	if (GC_DELREF(closure) == 0) {
		zend_objects_store_del(closure);
	}
}

/* Free values held by the executor. */
ZEND_API void zend_shutdown_executor_values(bool fast_shutdown)
{
	EG(flags) |= EG_FLAGS_IN_RESOURCE_SHUTDOWN;
	zend_close_rsrc_list(&EG(regular_list));

	/* No PHP callback functions should be called after this point. */
	EG(active) = 0;

	if (!fast_shutdown) {
		zval *zv;

		zend_hash_graceful_reverse_destroy(&EG(symbol_table));

		/* Constants may contain objects, destroy them before the object store. */
		if (EG(full_tables_cleanup)) {
			zend_hash_reverse_apply(EG(zend_constants), clean_non_persistent_constant_full);
		} else {
			zend_string *key;
			ZEND_HASH_MAP_REVERSE_FOREACH_STR_KEY_VAL(EG(zend_constants), key, zv) {
				zend_constant *c = Z_PTR_P(zv);
				if (_idx == EG(persistent_constants_count)) {
					break;
				}
				zval_ptr_dtor_nogc(&c->value);
				if (c->name) {
					zend_string_release_ex(c->name, 0);
				}
				if (c->filename) {
					zend_string_release_ex(c->filename, 0);
				}
				if (c->attributes) {
					zend_hash_release(c->attributes);
				}
				efree(c);
				zend_string_release_ex(key, 0);
			} ZEND_HASH_MAP_FOREACH_END_DEL();
		}

		zval_ptr_dtor(&EG(last_fatal_error_backtrace));
		ZVAL_UNDEF(&EG(last_fatal_error_backtrace));

		/* Release static properties and static variables prior to the final GC run,
		 * as they may hold GC roots. */
		ZEND_HASH_MAP_REVERSE_FOREACH_VAL(EG(function_table), zv) {
			zend_op_array *op_array = Z_PTR_P(zv);
			if (op_array->type == ZEND_INTERNAL_FUNCTION) {
				break;
			}
			if (ZEND_MAP_PTR(op_array->static_variables_ptr)) {
				HashTable *ht = ZEND_MAP_PTR_GET(op_array->static_variables_ptr);
				if (ht) {
					zend_array_destroy(ht);
					ZEND_MAP_PTR_SET(op_array->static_variables_ptr, NULL);
				}
			}
		} ZEND_HASH_FOREACH_END();
		ZEND_HASH_MAP_REVERSE_FOREACH_VAL(EG(class_table), zv) {
			zend_class_entry *ce = Z_PTR_P(zv);

			if (ce->default_static_members_count) {
				zend_cleanup_internal_class_data(ce);
			}

			if (ZEND_MAP_PTR(ce->mutable_data)) {
				if (ZEND_MAP_PTR_GET_IMM(ce->mutable_data)) {
					zend_cleanup_mutable_class_data(ce);
				}
			} else if (ce->type == ZEND_USER_CLASS && !(ce->ce_flags & ZEND_ACC_IMMUTABLE)) {
				/* Constants may contain objects, destroy the values before the object store. */
				zend_class_constant *c;
				ZEND_HASH_MAP_FOREACH_PTR(&ce->constants_table, c) {
					if (c->ce == ce) {
						zval_ptr_dtor_nogc(&c->value);
						ZVAL_UNDEF(&c->value);
					}
				} ZEND_HASH_FOREACH_END();

				/* properties may contain objects as well */
				if (ce->default_properties_table) {
					zval *p = ce->default_properties_table;
					zval *end = p + ce->default_properties_count;

					while (p != end) {
						i_zval_ptr_dtor(p);
						ZVAL_UNDEF(p);
						p++;
					}
				}
			}

			if (ce->type == ZEND_USER_CLASS && ce->backed_enum_table) {
				ZEND_ASSERT(!(ce->ce_flags & ZEND_ACC_IMMUTABLE));
				zend_hash_release(ce->backed_enum_table);
				ce->backed_enum_table = NULL;
			}

			if (ce->ce_flags & ZEND_HAS_STATIC_IN_METHODS) {
				zend_op_array *op_array;
				ZEND_HASH_MAP_FOREACH_PTR(&ce->function_table, op_array) {
					if (op_array->type == ZEND_USER_FUNCTION) {
						if (ZEND_MAP_PTR(op_array->static_variables_ptr)) {
							HashTable *ht = ZEND_MAP_PTR_GET(op_array->static_variables_ptr);
							if (ht) {
								zend_array_destroy(ht);
								ZEND_MAP_PTR_SET(op_array->static_variables_ptr, NULL);
							}
						}
					}
				} ZEND_HASH_FOREACH_END();

				if (ce->num_hooked_props) {
					zend_property_info *prop_info;
					ZEND_HASH_MAP_FOREACH_PTR(&ce->properties_info, prop_info) {
						if (prop_info->ce == ce) {
							if (prop_info->hooks) {
								for (uint32_t i = 0; i < ZEND_PROPERTY_HOOK_COUNT; i++) {
									if (prop_info->hooks[i]) {
										ZEND_ASSERT(ZEND_USER_CODE(prop_info->hooks[i]->type));
										op_array = &prop_info->hooks[i]->op_array;
										if (ZEND_MAP_PTR(op_array->static_variables_ptr)) {
											HashTable *ht = ZEND_MAP_PTR_GET(op_array->static_variables_ptr);
											if (ht) {
												zend_array_destroy(ht);
												ZEND_MAP_PTR_SET(op_array->static_variables_ptr, NULL);
											}
										}
									}
								}
							}
						}
					} ZEND_HASH_FOREACH_END();
				}
			}
		} ZEND_HASH_FOREACH_END();

		/* Also release error and exception handlers, which may hold objects. */
		if (Z_TYPE(EG(user_error_handler)) != IS_UNDEF) {
			zval_ptr_dtor(&EG(user_error_handler));
			ZVAL_UNDEF(&EG(user_error_handler));
		}

		if (Z_TYPE(EG(user_exception_handler)) != IS_UNDEF) {
			zval_ptr_dtor(&EG(user_exception_handler));
			ZVAL_UNDEF(&EG(user_exception_handler));
		}

		zend_stack_clean(&EG(user_error_handlers_error_reporting), NULL, 1);
		zend_stack_clean(&EG(user_error_handlers), (void (*)(void *))ZVAL_PTR_DTOR, 1);
		zend_stack_clean(&EG(user_exception_handlers), (void (*)(void *))ZVAL_PTR_DTOR, 1);

		zend_hash_clean(&EG(callable_convert_cache));
		zend_hash_clean(&EG(partial_function_application_cache));
		zend_stack_clean(&EG(lambda_cache), (void (*)(void *)) lambda_dtor, 1);

#if ZEND_DEBUG
		if (!CG(unclean_shutdown)) {
			gc_collect_cycles();
		}
#endif
	} else {
		/* may be used by zend_error_zstr_at before init_executor */
		ZVAL_UNDEF(&EG(user_error_handler));
		ZVAL_UNDEF(&EG(user_exception_handler));
		memset(&EG(user_error_handlers_error_reporting), 0, sizeof(EG(user_error_handlers_error_reporting)));
		memset(&EG(user_error_handlers), 0, sizeof(EG(user_error_handlers)));
		memset(&EG(user_exception_handlers), 0, sizeof(EG(user_exception_handlers)));

		zend_hash_discard(EG(zend_constants), EG(persistent_constants_count));
	}

	zend_objects_store_free_object_storage(&EG(objects_store), fast_shutdown);

	/* may be used by zend_error_zstr_at before init_executor */
	ZVAL_UNDEF(&EG(last_fatal_error_backtrace));
	EG(record_errors) = false;
	memset(&EG(errors), 0, sizeof(EG(errors)));
	EG(error_handling) = EH_NORMAL;
	EG(exception) = NULL;
}

void shutdown_executor(void) /* {{{ */
{
#if ZEND_DEBUG
	bool fast_shutdown = 0;
#elif defined(__SANITIZE_ADDRESS__)
	char *force_fast_shutdown = getenv("ZEND_ASAN_FORCE_FAST_SHUTDOWN");
	bool fast_shutdown = (
		is_zend_mm()
		|| (force_fast_shutdown && ZEND_ATOL(force_fast_shutdown))
	) && !EG(full_tables_cleanup);
#else
	bool fast_shutdown = is_zend_mm() && !EG(full_tables_cleanup);
#endif

	zend_try {
		zend_stream_shutdown();
	} zend_end_try();

	/* PHP Modules (experimental): tear down the per-request module registry. */
	if (EG(module_registry)) {
		zend_hash_destroy(EG(module_registry));
		pefree(EG(module_registry), 0);
		EG(module_registry) = NULL;
	}
	zend_module_autoload_probe_reset();
	if (EG(module_resolved)) {
		zend_hash_destroy(EG(module_resolved));
		efree(EG(module_resolved));
		EG(module_resolved) = NULL;
	}
	if (EG(module_pending_classes)) {
		zend_hash_destroy(EG(module_pending_classes));
		efree(EG(module_pending_classes));
		EG(module_pending_classes) = NULL;
	}
	if (EG(module_const_owners)) {
		zend_hash_destroy(EG(module_const_owners));
		efree(EG(module_const_owners));
		EG(module_const_owners) = NULL;
	}

	zend_shutdown_executor_values(fast_shutdown);

	zend_weakrefs_shutdown();
	zend_max_execution_timer_shutdown();
	zend_fiber_shutdown();

	zend_try {
		zend_llist_apply(&zend_extensions, (llist_apply_func_t) zend_extension_deactivator);
	} zend_end_try();

	if (fast_shutdown) {
		/* Fast Request Shutdown
		 * =====================
		 * Zend Memory Manager frees memory by its own. We don't have to free
		 * each allocated block separately.
		 */
		zend_hash_discard(EG(function_table), EG(persistent_functions_count));
		zend_hash_discard(EG(class_table), EG(persistent_classes_count));
		EG(objects_store).object_buckets = NULL;
		EG(objects_store).top = 1;
	} else {
		zend_vm_stack_destroy();
		zend_vm_stack_destroy_caches();

		if (EG(full_tables_cleanup)) {
			zend_hash_reverse_apply(EG(function_table), clean_non_persistent_function_full);
			zend_hash_reverse_apply(EG(class_table), clean_non_persistent_class_full);
		} else {
			zend_string *key;
			zval *zv;
			ZEND_HASH_MAP_REVERSE_FOREACH_STR_KEY_VAL(EG(function_table), key, zv) {
				zend_function *func = Z_PTR_P(zv);
				if (_idx == EG(persistent_functions_count)) {
					break;
				}
				destroy_op_array(&func->op_array);
				zend_string_release_ex(key, 0);
			} ZEND_HASH_MAP_FOREACH_END_DEL();

			ZEND_HASH_MAP_REVERSE_FOREACH_STR_KEY_VAL(EG(class_table), key, zv) {
				if (_idx == EG(persistent_classes_count)) {
					break;
				}
				destroy_zend_class(zv);
				zend_string_release_ex(key, 0);
			} ZEND_HASH_MAP_FOREACH_END_DEL();
		}

		while (EG(symtable_cache_ptr) > EG(symtable_cache)) {
			EG(symtable_cache_ptr)--;
			zend_hash_destroy(*EG(symtable_cache_ptr));
			FREE_HASHTABLE(*EG(symtable_cache_ptr));
		}

		zend_hash_destroy(&EG(included_files));
		zend_hash_destroy(&EG(autoload_current_classnames));

		zend_stack_destroy(&EG(user_error_handlers_error_reporting));
		zend_stack_destroy(&EG(user_error_handlers));
		zend_stack_destroy(&EG(user_exception_handlers));
		zend_lazy_objects_destroy(&EG(lazy_objects_store));
		zend_objects_store_destroy(&EG(objects_store));

		if (EG(ht_iterators) != EG(ht_iterators_slots)) {
			efree(EG(ht_iterators));
		}

		zend_hash_destroy(&EG(callable_convert_cache));
		zend_hash_destroy(&EG(partial_function_application_cache));
	}

#if ZEND_DEBUG
	if (EG(ht_iterators_used) && !CG(unclean_shutdown)) {
		zend_error(E_WARNING, "Leaked %" PRIu32 " hashtable iterators", EG(ht_iterators_used));
	}
#endif

	/* Check whether anyone is hogging the trampoline. */
	ZEND_ASSERT(EG(trampoline).common.function_name == NULL || CG(unclean_shutdown));

	EG(ht_iterators_used) = 0;

	zend_shutdown_fpu();
}
/* }}} */

/* return class name and "::" or "". */
ZEND_API const char *get_active_class_name(const char **space) /* {{{ */
{
	const zend_function *func;

	if (!zend_is_executing()) {
		if (space) {
			*space = "";
		}
		return "";
	}

	func = zend_active_function();

	switch (func->type) {
		case ZEND_USER_FUNCTION:
		case ZEND_INTERNAL_FUNCTION:
		{
			const zend_class_entry *ce = func->common.scope;

			if (space) {
				*space = ce ? "::" : "";
			}
			return ce ? ZSTR_VAL(ce->name) : "";
		}
		default:
			if (space) {
				*space = "";
			}
			return "";
	}
}
/* }}} */

ZEND_API const char *get_active_function_name(void) /* {{{ */
{
	const zend_function *func;

	if (!zend_is_executing()) {
		return NULL;
	}

	func = zend_active_function();

	switch (func->type) {
		case ZEND_USER_FUNCTION: {
				const zend_string *function_name = func->common.function_name;

				if (function_name) {
					return ZSTR_VAL(function_name);
				} else {
					return "main";
				}
			}
			break;
		case ZEND_INTERNAL_FUNCTION:
			return ZSTR_VAL(func->common.function_name);
			break;
		default:
			return NULL;
	}
}
/* }}} */

ZEND_API const zend_function *zend_active_function_ex(const zend_execute_data *execute_data)
{
	const zend_function *func = EX(func);

	/* Resolve function if op is a frameless call. */
	if (ZEND_USER_CODE(func->type)) {
		const zend_op *op = EX(opline);
		if (ZEND_OP_IS_FRAMELESS_ICALL(op->opcode)) {
			func = ZEND_FLF_FUNC(op);
		}
	}

	return func;
}

ZEND_API zend_string *get_active_function_or_method_name(void) /* {{{ */
{
	ZEND_ASSERT(zend_is_executing());

	return get_function_or_method_name(zend_active_function());
}
/* }}} */

ZEND_API zend_string *get_function_or_method_name(const zend_function *func) /* {{{ */
{
	if (func->common.scope && func->common.function_name) {
		return zend_create_member_string(func->common.scope->name, func->common.function_name);
	}

	return func->common.function_name ? zend_string_copy(func->common.function_name) : ZSTR_INIT_LITERAL("main", 0);
}
/* }}} */

ZEND_API const char *get_active_function_arg_name(uint32_t arg_num) /* {{{ */
{
	if (!zend_is_executing()) {
		return NULL;
	}

	const zend_function *func = zend_active_function();

	return get_function_arg_name(func, arg_num);
}
/* }}} */

ZEND_API const char *get_function_arg_name(const zend_function *func, uint32_t arg_num) /* {{{ */
{
	if (!func || arg_num == 0 || func->common.num_args < arg_num) {
		return NULL;
	}

	return ZSTR_VAL(func->common.arg_info[arg_num - 1].name);
}
/* }}} */

ZEND_API const char *zend_get_executed_filename(void) /* {{{ */
{
	const zend_string *filename = zend_get_executed_filename_ex();
	return filename != NULL ? ZSTR_VAL(filename) : "[no active file]";
}
/* }}} */

ZEND_API zend_string *zend_get_executed_filename_ex(void) /* {{{ */
{
	zend_string *filename_override = EG(filename_override);
	if (filename_override != NULL) {
		return filename_override;
	}

	const zend_execute_data *ex = EG(current_execute_data);

	while (ex && (!ex->func || !ZEND_USER_CODE(ex->func->type))) {
		ex = ex->prev_execute_data;
	}
	if (ex) {
		return ex->func->op_array.filename;
	} else {
		return NULL;
	}
}
/* }}} */

static bool zend_is_frame_opline(const zend_op_array *op_array, const zend_op *opline)
{
	/* Trampolines and dummy frames (e.g. for attributes) point outside their opcodes */
	if (op_array->fn_flags & ZEND_ACC_CALL_VIA_TRAMPOLINE) {
		return opline != NULL;
	}
	if (opline >= op_array->opcodes && opline < op_array->opcodes + op_array->last) {
		return true;
	}
	return opline >= EG(exception_op) && opline < EG(exception_op) + sizeof(EG(exception_op)) / sizeof(zend_op);
}

ZEND_API uint32_t zend_get_executed_lineno(void) /* {{{ */
{
	zend_long lineno_override = EG(lineno_override);
	if (lineno_override != -1) {
		return lineno_override;
	}

	const zend_execute_data *ex = EG(current_execute_data);

	while (ex && (!ex->func || !ZEND_USER_CODE(ex->func->type))) {
		ex = ex->prev_execute_data;
	}
	if (ex) {
		if (!zend_is_frame_opline(&ex->func->op_array, ex->opline)) {
			/* Missing SAVE_OPLINE()? Falling back to first line of function */
			return ex->func->op_array.opcodes[0].lineno;
		}
		if (EG(exception) && ex->opline->opcode == ZEND_HANDLE_EXCEPTION &&
		    ex->opline->lineno == 0 && EG(opline_before_exception)) {
			return EG(opline_before_exception)->lineno;
		}
		return ex->opline->lineno;
	} else {
		return 0;
	}
}
/* }}} */

ZEND_API zend_class_entry *zend_get_executed_scope(void) /* {{{ */
{
	const zend_execute_data *ex = EG(current_execute_data);

	while (1) {
		if (!ex) {
			return NULL;
		} else if (ex->func && (ZEND_USER_CODE(ex->func->type) || ex->func->common.scope)) {
			return ex->func->common.scope;
		}
		ex = ex->prev_execute_data;
	}
}
/* }}} */

ZEND_API bool zend_is_executing(void) /* {{{ */
{
	return EG(current_execute_data) != 0;
}
/* }}} */

ZEND_API zend_result ZEND_FASTCALL zval_update_constant_with_ctx(zval *p, zend_class_entry *scope, zend_ast_evaluate_ctx *ctx)
{
	if (Z_TYPE_P(p) == IS_CONSTANT_AST) {
		zend_ast *ast = Z_ASTVAL_P(p);

		if (ast->kind == ZEND_AST_CONSTANT) {
			zend_string *name = zend_ast_get_constant_name(ast);
			const zval *zv = zend_get_constant_ex(name, scope, ast->attr);
			if (UNEXPECTED(zv == NULL)) {
				return FAILURE;
			}

			zval_ptr_dtor_nogc(p);
			ZVAL_COPY_OR_DUP(p, zv);
		} else {
			zval tmp;
			bool short_circuited;

			// Increase the refcount during zend_ast_evaluate to avoid releasing the ast too early
			// on nested calls to zval_update_constant_ex which can happen when retriggering ast
			// evaluation during autoloading.
			zend_ast_ref *ast_ref = Z_AST_P(p);
			bool ast_is_refcounted = !(GC_FLAGS(ast_ref) & GC_IMMUTABLE);
			if (ast_is_refcounted) {
				GC_ADDREF(ast_ref);
			}
			zend_result result = zend_ast_evaluate_ex(&tmp, ast, scope, &short_circuited, ctx) != SUCCESS;
			if (ast_is_refcounted && !GC_DELREF(ast_ref)) {
				rc_dtor_func((zend_refcounted *)ast_ref);
			}
			if (UNEXPECTED(result != SUCCESS)) {
				return FAILURE;
			}
			zval_ptr_dtor_nogc(p);
			ZVAL_COPY_VALUE(p, &tmp);
		}
	}
	return SUCCESS;
}
/* }}} */

ZEND_API zend_result ZEND_FASTCALL zval_update_constant_ex(zval *p, zend_class_entry *scope)
{
	zend_ast_evaluate_ctx ctx = {0};
	return zval_update_constant_with_ctx(p, scope, &ctx);
}

ZEND_API zend_result ZEND_FASTCALL zval_update_constant(zval *pp) /* {{{ */
{
	return zval_update_constant_ex(pp, EG(current_execute_data) ? zend_get_executed_scope() : CG(active_class_entry));
}
/* }}} */

zend_result _call_user_function_impl(zval *object, zval *function_name, zval *retval_ptr, uint32_t param_count, zval params[], HashTable *named_params) /* {{{ */
{
	zend_fcall_info fci;

	fci.size = sizeof(fci);
	if (object) {
		ZEND_ASSERT(Z_TYPE_P(object) == IS_OBJECT);
		fci.object = Z_OBJ_P(object);
	} else {
		fci.object = NULL;
	}
	ZVAL_COPY_VALUE(&fci.function_name, function_name);
	fci.retval = retval_ptr;
	fci.param_count = param_count;
	fci.params = params;
	fci.named_params = named_params;
	fci.consumed_args = 0;

	return zend_call_function(&fci, NULL);
}
/* }}} */

zend_result zend_call_function(zend_fcall_info *fci, zend_fcall_info_cache *fci_cache) /* {{{ */
{
	zend_execute_data *call;
	zend_fcall_info_cache fci_cache_local;
	zend_function *func;
	uint32_t call_info;
	void *object_or_called_scope;
	zend_object *pinned_this = NULL;

	ZVAL_UNDEF(fci->retval);

	if (!EG(active)) {
		return FAILURE; /* executor is already inactive */
	}
	if (ZEND_HAS_OOM()) {
		/* Throws UnwindExit if the OOM is pending. If not pending, acts as if executor is inactive. */
		zend_handle_delayed_oom();
		ZEND_ASSERT(EG(exception));
	}
	if (EG(exception)) {
		if (fci_cache) {
			zend_release_fcall_info_cache(fci_cache);
		}
		return SUCCESS; /* we would result in an unstable executor otherwise */
	}

	if (!fci_cache || !ZEND_FCC_INITIALIZED(*fci_cache)) {
		ZEND_ASSERT(ZEND_FCI_INITIALIZED(*fci) && "Initialized FCI is required if FCC is not initialized");
		char *error = NULL;

		if (!fci_cache) {
			fci_cache = &fci_cache_local;
		}

		if (!zend_is_callable_ex(&fci->function_name, fci->object, 0, NULL, fci_cache, &error)) {
			ZEND_ASSERT(error && "Should have error if not callable");
			if (EG(exception)) {
				efree(error);
				return SUCCESS;
			}
			zend_string *callable_name
				= zend_get_callable_name_ex(&fci->function_name, fci->object);
			zend_throw_error(NULL, "Invalid callback %pS, %s", callable_name, error);
			efree(error);
			zend_string_release_ex(callable_name, 0);
			return SUCCESS;
		}

		ZEND_ASSERT(!error);
	}

	func = fci_cache->function_handler;
	if ((func->common.fn_flags & ZEND_ACC_STATIC) || !fci_cache->object) {
		object_or_called_scope = fci_cache->called_scope;
		call_info = ZEND_CALL_TOP_FUNCTION | ZEND_CALL_DYNAMIC;
	} else {
		object_or_called_scope = fci_cache->object;
		call_info = ZEND_CALL_TOP_FUNCTION | ZEND_CALL_DYNAMIC | ZEND_CALL_HAS_THIS;
		pinned_this = zend_object_copy(fci_cache->object);
	}

	if (UNEXPECTED(func->common.fn_flags & ZEND_ACC_DEPRECATED)) {
		zend_deprecated_function(func);

		if (UNEXPECTED(EG(exception))) {
			zend_release_fcall_info_cache(fci_cache);
			if (pinned_this) {
				OBJ_RELEASE(pinned_this);
			}
			return SUCCESS;
		}
	}

#ifdef ZEND_CHECK_STACK_LIMIT
	if (UNEXPECTED(zend_call_stack_overflowed(EG(stack_limit)))) {
		zend_call_stack_size_error();
		zend_release_fcall_info_cache(fci_cache);
		if (pinned_this) {
			OBJ_RELEASE(pinned_this);
		}
		return SUCCESS;
	}
#endif

	call = zend_vm_stack_push_call_frame(call_info,
		func, fci->param_count, object_or_called_scope);
	uint32_t consumed_args = fci->param_count ? fci->consumed_args : 0;

	ZEND_ASSERT((consumed_args & (consumed_args - 1)) == 0);

	for (uint32_t i = 0; i < fci->param_count; i++) {
		zval *param = ZEND_CALL_ARG(call, i+1);
		zval *arg = &fci->params[i];
		bool must_wrap = false;
		if (UNEXPECTED(Z_ISUNDEF_P(arg))) {
			/* Allow forwarding undef slots. This is only used by Closure::__invoke(). */
			ZVAL_UNDEF(param);
			ZEND_ADD_CALL_FLAG(call, ZEND_CALL_MAY_HAVE_UNDEF);
			continue;
		}

		if (ARG_SHOULD_BE_SENT_BY_REF(func, i + 1)) {
			if (UNEXPECTED(!Z_ISREF_P(arg))) {
				if (!ARG_MAY_BE_SENT_BY_REF(func, i + 1)) {
					/* By-value send is not allowed -- emit a warning,
					 * and perform the call with the value wrapped in a reference. */
					zend_param_must_be_ref(func, i + 1);
					must_wrap = true;
					if (UNEXPECTED(EG(exception))) {
						ZEND_CALL_NUM_ARGS(call) = i;
cleanup_args:
						zend_vm_stack_free_args(call);
						if (ZEND_CALL_INFO(call) & ZEND_CALL_HAS_EXTRA_NAMED_PARAMS) {
							zend_free_extra_named_params(call->extra_named_params);
						}
						zend_vm_stack_free_call_frame(call);
						zend_release_fcall_info_cache(fci_cache);
						if (pinned_this) {
							OBJ_RELEASE(pinned_this);
						}
						return SUCCESS;
					}
				}
			}
		} else {
			if (Z_ISREF_P(arg) &&
			    !(func->common.fn_flags & ZEND_ACC_CALL_VIA_TRAMPOLINE)) {
				/* don't separate references for __call */
				arg = Z_REFVAL_P(arg);
			}
		}

		if (EXPECTED(!must_wrap)) {
			if (EXPECTED(consumed_args == 0)
					|| !zend_fci_is_consumed_arg(consumed_args, i)
					|| Z_ISREF_P(arg)
					|| arg != &fci->params[i]) {
				ZVAL_COPY(param, arg);
			} else {
				ZVAL_COPY_VALUE(param, arg);
				ZVAL_UNDEF(arg);
			}
		} else {
			Z_TRY_ADDREF_P(arg);
			ZVAL_NEW_REF(param, arg);
		}
	}

	if (fci->named_params) {
		zend_string *name;
		zval *arg;
		uint32_t arg_num = ZEND_CALL_NUM_ARGS(call) + 1;
		bool have_named_params = false;
		ZEND_HASH_FOREACH_STR_KEY_VAL(fci->named_params, name, arg) {
			bool must_wrap = false;
			zval *target;
			if (name) {
				void *cache_slot[2] = {NULL, NULL};
				have_named_params = true;
				target = zend_handle_named_arg(&call, name, &arg_num, cache_slot);
				if (!target) {
					goto cleanup_args;
				}
			} else {
				if (have_named_params) {
					zend_throw_error(NULL,
						"Cannot use positional argument after named argument");
					goto cleanup_args;
				}

				zend_vm_stack_extend_call_frame(&call, arg_num - 1, 1);
				target = ZEND_CALL_ARG(call, arg_num);
			}

			if (ARG_SHOULD_BE_SENT_BY_REF(func, arg_num)) {
				if (UNEXPECTED(!Z_ISREF_P(arg))) {
					if (!ARG_MAY_BE_SENT_BY_REF(func, arg_num)) {
						/* By-value send is not allowed -- emit a warning,
						 * and perform the call with the value wrapped in a reference. */
						zend_param_must_be_ref(func, arg_num);
						must_wrap = true;
						if (UNEXPECTED(EG(exception))) {
							goto cleanup_args;
						}
					}
				}
			} else {
				if (Z_ISREF_P(arg) &&
					!(func->common.fn_flags & ZEND_ACC_CALL_VIA_TRAMPOLINE)) {
					/* don't separate references for __call */
					arg = Z_REFVAL_P(arg);
				}
			}

			if (EXPECTED(!must_wrap)) {
				ZVAL_COPY(target, arg);
			} else {
				Z_TRY_ADDREF_P(arg);
				ZVAL_NEW_REF(target, arg);
			}
			if (!name) {
				ZEND_CALL_NUM_ARGS(call)++;
				arg_num++;
			}
		} ZEND_HASH_FOREACH_END();
	}

	if (UNEXPECTED(ZEND_CALL_INFO(call) & ZEND_CALL_MAY_HAVE_UNDEF)) {
		/* zend_handle_undef_args assumes prev_execute_data is initialized. */
		call->prev_execute_data = NULL;
		if (zend_handle_undef_args(call) == FAILURE) {
			zend_vm_stack_free_args(call);
			zend_vm_stack_free_call_frame(call);
			zend_release_fcall_info_cache(fci_cache);
			if (pinned_this) {
				OBJ_RELEASE(pinned_this);
			}
			return SUCCESS;
		}
	}

	if (UNEXPECTED(func->op_array.fn_flags & ZEND_ACC_CLOSURE)) {
		uint32_t call_info;

		GC_ADDREF(ZEND_CLOSURE_OBJECT(func));
		call_info = ZEND_CALL_CLOSURE;
		if (func->common.fn_flags & ZEND_ACC_FAKE_CLOSURE) {
			call_info |= ZEND_CALL_FAKE_CLOSURE;
		}
		ZEND_ADD_CALL_FLAG(call, call_info);
	}

	if (func->common.fn_flags & ZEND_ACC_CALL_VIA_TRAMPOLINE) {
		fci_cache->function_handler = NULL;
	}

	const zend_class_entry *orig_fake_scope = EG(fake_scope);
	EG(fake_scope) = NULL;
	if (func->type == ZEND_USER_FUNCTION) {
		uint32_t orig_jit_trace_num = EG(jit_trace_num);

		zend_init_func_execute_data(call, &func->op_array, fci->retval);
		ZEND_OBSERVER_FCALL_BEGIN(call);
		zend_execute_ex(call);
		EG(jit_trace_num) = orig_jit_trace_num;
	} else {
		ZEND_ASSERT(func->type == ZEND_INTERNAL_FUNCTION);
		ZVAL_NULL(fci->retval);
		call->prev_execute_data = EG(current_execute_data);
		EG(current_execute_data) = call;
#if ZEND_DEBUG
		bool should_throw = zend_internal_call_should_throw(func, call);
#endif
		ZEND_OBSERVER_FCALL_BEGIN(call);
		if (EXPECTED(zend_execute_internal == NULL)) {
			/* saves one function call if zend_execute_internal is not used */
			func->internal_function.handler(call, fci->retval);
		} else {
			zend_execute_internal(call, fci->retval);
		}

#if ZEND_DEBUG
		if (!EG(exception) && !ZEND_HAS_OOM() && call->func) {
			if (should_throw) {
				zend_internal_call_arginfo_violation(call->func);
			}
			if (call->func->common.fn_flags & ZEND_ACC_HAS_RETURN_TYPE) {
				bool result = zend_verify_internal_return_type(call->func, fci->retval);
				ZEND_ASSERT(result);
			}
			ZEND_ASSERT(((call->func->common.fn_flags & ZEND_ACC_RETURN_REFERENCE) && !zend_return_should_unwrap_ref(call))
				? Z_ISREF_P(fci->retval) : !Z_ISREF_P(fci->retval));
			ZEND_ASSERT(!(call->func->common.fn_flags2 & ZEND_ACC2_FORBID_DYN_CALLS));
		}
#endif
		ZEND_OBSERVER_FCALL_END(call, fci->retval);
		EG(current_execute_data) = call->prev_execute_data;
		zend_vm_stack_free_args(call);
		if (UNEXPECTED(ZEND_CALL_INFO(call) & ZEND_CALL_HAS_EXTRA_NAMED_PARAMS)) {
			zend_array_release(call->extra_named_params);
		}

		if (EG(exception)) {
			zval_ptr_dtor(fci->retval);
			ZVAL_UNDEF(fci->retval);
		}
	}

	if (UNEXPECTED(atomic_load_explicit(&EG(vm_interrupt), memory_order_relaxed))
	 && EXPECTED(atomic_exchange(&EG(vm_interrupt), false))) {
		if (atomic_load(&EG(timed_out))) {
			zend_timeout();
		} else if (ZEND_HAS_OOM()) {
			zend_handle_delayed_oom();
			zval_ptr_dtor(fci->retval);
			ZVAL_UNDEF(fci->retval);
		} else if (zend_interrupt_function) {
			zend_interrupt_function(EG(current_execute_data));
		}
	}

	if (UNEXPECTED(ZEND_CALL_INFO(call) & ZEND_CALL_RELEASE_THIS)) {
		OBJ_RELEASE(Z_OBJ(call->This));
	}

	EG(fake_scope) = orig_fake_scope;

	if (pinned_this) {
		OBJ_RELEASE(pinned_this);
	}

	zend_vm_stack_free_call_frame(call);

	if (UNEXPECTED(EG(exception))) {
		if (UNEXPECTED(!EG(current_execute_data))) {
			zend_throw_exception_internal(NULL);
		} else if (EG(current_execute_data)->func &&
		           ZEND_USER_CODE(EG(current_execute_data)->func->common.type)) {
			zend_rethrow_exception(EG(current_execute_data));
		}
	}

	return SUCCESS;
}
/* }}} */

ZEND_API void zend_call_known_function_ex(
		zend_function *fn, zend_object *this_ptr, zend_class_entry *called_scope, zval *retval_ptr,
		uint32_t param_count, zval *params, HashTable *named_params, uint32_t consumed_args)
{
	zval retval;
	zend_fcall_info fci;
	zend_fcall_info_cache fcic;

	ZEND_ASSERT(fn && "zend_function must be passed!");

	fci.size = sizeof(fci);
	fci.retval = retval_ptr ? retval_ptr : &retval;
	fci.param_count = param_count;
	fci.params = params;
	fci.named_params = named_params;
	fci.consumed_args = consumed_args;
	/* Unused */
	ZVAL_UNDEF(&fci.function_name);
	fci.object = NULL;

	fcic.function_handler = fn;
	fcic.object = this_ptr;
	fcic.called_scope = called_scope;

	zend_result result = zend_call_function(&fci, &fcic);
	if (UNEXPECTED(result == FAILURE)) {
		if (!EG(exception)) {
			zend_error_noreturn(E_CORE_ERROR, "Couldn't execute method %s%s%s",
				fn->common.scope ? ZSTR_VAL(fn->common.scope->name) : "",
				fn->common.scope ? "::" : "", ZSTR_VAL(fn->common.function_name));
		}
	}

	if (!retval_ptr) {
		zval_ptr_dtor(&retval);
	}
}

ZEND_API void zend_call_known_instance_method_with_2_params(
		zend_function *fn, zend_object *this_ptr, zval *retval_ptr, zval *param1, zval *param2)
{
	zval params[2];
	ZVAL_COPY_VALUE(&params[0], param1);
	ZVAL_COPY_VALUE(&params[1], param2);
	zend_call_known_instance_method(fn, this_ptr, retval_ptr, 2, params);
}

ZEND_API zend_result zend_call_method_if_exists_ex(
		zend_object *this_ptr, zend_string *method_name, zval *retval_ptr,
		uint32_t param_count, zval *params, HashTable *named_params, char **error
) {
	zval zval_method;
	zend_fcall_info_cache fcc;

	ZVAL_STR(&zval_method, method_name);

	if (UNEXPECTED(!zend_is_callable_ex(&zval_method, this_ptr, IS_CALLABLE_SUPPRESS_DEPRECATIONS, NULL, &fcc, error))) {
		ZVAL_UNDEF(retval_ptr);
		return FAILURE;
	}

	zend_call_known_fcc(&fcc, retval_ptr, param_count, params, named_params);
	/* Need to free potential trampoline (__call/__callStatic) copied function handler before releasing the closure */
	zend_release_fcall_info_cache(&fcc);
	return SUCCESS;
}

/* 0-9 a-z A-Z _ \ 0x80-0xff */
static const uint32_t valid_chars[8] = {
	0x00000000,
	0x03ff0000,
	0x97fffffe,
	0x07fffffe,
	0xffffffff,
	0xffffffff,
	0xffffffff,
	0xffffffff,
};

ZEND_API bool zend_is_valid_class_name(const zend_string *name) {
	for (size_t i = 0; i < ZSTR_LEN(name); i++) {
		unsigned char c = ZSTR_VAL(name)[i];
		if (!ZEND_BIT_TEST(valid_chars, c)) {
			return 0;
		}
	}
	return 1;
}


/* PHP Modules: a class name that missed autoload may still be a module member that has no
 * file of its own: a member defined inline in its module's definition, or a member name (an
 * `as` alias, or the tail of a sub-namespaced member) that the module's claims map to the
 * member. Both need the module's definition, which the autoloader finds under the module's
 * own name -- a prefix of the member's. Walk the prefixes, longest first: an existing class
 * ends the walk (a module is consulted; anything else means no module here), a missing one is
 * autoloaded. Only on a miss, so loaded classes and successful autoloads pay nothing. */
/* PHP Modules: a module function is namespaced ("M\\f"), declared when its module's definition
 * runs. Called when a qualified call to `name` found no function: loads module "M" (the name's
 * namespace) if it is one, and looks again. NULL if there is no such module function (or an
 * exception was thrown while loading). */
ZEND_API zend_function *zend_module_function_autoload(zend_string *name)
{
	const char *v = ZSTR_VAL(name);
	size_t len = ZSTR_LEN(name);
	if (len && v[0] == '\\') {
		v++;
		len--;
	}
	const char *sep = zend_memrchr(v, '\\', len);
	if (!sep || sep == v || zend_is_compiling()) {
		return NULL;
	}
	zend_string *mname = zend_string_init(v, (size_t) (sep - v), 0);
	zend_class_entry *ce = zend_lookup_class(mname);
	zend_string_release(mname);
	if (!ce || !(ce->ce_flags2 & ZEND_ACC2_MODULE) || EG(exception)) {
		return NULL;
	}
	zend_function *fbc = zend_hash_str_find_ptr_lc(EG(function_table), v, len);
	if (fbc && fbc->type == ZEND_USER_FUNCTION && !RUN_TIME_CACHE(&fbc->op_array)) {
		zend_init_func_run_time_cache(&fbc->op_array);
	}
	return fbc;
}

ZEND_API void zend_module_autoload_probe_reset(void)
{
	if (EG(module_probe_misses)) {
		zend_hash_destroy(EG(module_probe_misses));
		efree(EG(module_probe_misses));
		EG(module_probe_misses) = NULL;
	}
}

/* PHP Modules: the module that declares class entry `ce`, for messages. */
static zend_string *zend_module_owner_name(const zend_class_entry *ce)
{
	return zend_string_init(ZSTR_VAL(ce->name), ce->module_len, 0);
}

/* PHP Modules: inline class member `lc_name` of a module definition, waiting unlinked under
 * runtime definition key `rtd_key`, becomes pending for this request: declared on its first
 * lookup (zend_module_bind_pending_class()). Called by ZEND_DECLARE_MODULE. A class of that
 * name that already exists and is not this member is an error. */
ZEND_API void zend_module_pend_class(zend_string *lc_name, zend_string *rtd_key)
{
	zval *rtd = zend_hash_find(EG(class_table), rtd_key);
	if (!rtd) {
		/* Already declared: by preloading, or earlier this request */
		return;
	}
	zend_class_entry *existing = zend_hash_find_ptr(EG(class_table), lc_name);
	if (existing) {
		zend_class_entry *member = Z_PTR_P(rtd);
		if ((existing->ce_flags2 & ZEND_ACC2_MODULE_MEMBER)
		 && existing->module_len == member->module_len
		 && zend_binary_strncasecmp(ZSTR_VAL(existing->name), existing->module_len,
				ZSTR_VAL(member->name), member->module_len, member->module_len) == 0) {
			zend_class_redeclaration_error(E_COMPILE_ERROR, existing);
		}
		zend_error_noreturn(E_COMPILE_ERROR,
			"Claimed symbol \"%s\" exists, but is not a module member", ZSTR_VAL(member->name));
	}
	if (!EG(module_pending_classes)) {
		EG(module_pending_classes) = emalloc(sizeof(HashTable));
		zend_hash_init(EG(module_pending_classes), 8, NULL, ZVAL_PTR_DTOR, 0);
	}
	zval zv;
	ZVAL_STR_COPY(&zv, rtd_key);
	zend_hash_update(EG(module_pending_classes), lc_name, &zv);
}

/* PHP Modules: declare pending inline module member `lc_name` (see zend_module_pend_class()),
 * linking it like ZEND_DECLARE_CLASS would. NULL if it isn't pending, or if linking failed
 * (an exception, e.g. its parent was not found): it then stays pending, so the next lookup
 * tries again. The caller guards against re-entry (EG(autoload_current_classnames)). */
ZEND_API zend_class_entry *zend_module_bind_pending_class(zend_string *lc_name)
{
	zval *pending = EG(module_pending_classes)
		? zend_hash_find(EG(module_pending_classes), lc_name) : NULL;
	if (!pending) {
		return NULL;
	}
	zval names[2];   /* lc name, runtime definition key: zend_bind_class_in_slot()'s pair */
	ZVAL_STR_COPY(&names[0], lc_name);
	ZVAL_STR_COPY(&names[1], Z_STR_P(pending));
	/* No longer pending while it binds: a clash check must not see it */
	zend_hash_del(EG(module_pending_classes), lc_name);
	zend_class_entry *ce = NULL;
	zval *slot = zend_hash_find(EG(class_table), Z_STR(names[1]));
	if (slot) {
		ce = zend_bind_class_in_slot(slot, names, NULL);
		if (!ce && zend_hash_exists(EG(class_table), Z_STR(names[1]))) {
			/* Linking failed; zend_bind_class_in_slot() put it back under its key */
			zval again;
			ZVAL_STR_COPY(&again, Z_STR(names[1]));
			zend_hash_update(EG(module_pending_classes), lc_name, &again);
		}
	}
	zval_ptr_dtor_str(&names[0]);
	zval_ptr_dtor_str(&names[1]);
	return ce;
}

/* PHP Modules: declaring class `name` (lowercased `lc_name`) that a loaded module definition
 * declares inline, and that isn't declared yet, is an error: the name is the module's. */
ZEND_API void zend_module_check_pending_class_clash(zend_string *lc_name, const zend_string *name)
{
	zval *pending = EG(module_pending_classes)
		? zend_hash_find(EG(module_pending_classes), lc_name) : NULL;
	if (!pending) {
		return;
	}
	zval *slot = zend_hash_find(EG(class_table), Z_STR_P(pending));
	zend_string *module = slot ? zend_module_owner_name(Z_PTR_P(slot)) : NULL;
	zend_error_noreturn(E_COMPILE_ERROR,
		"Cannot declare \"%s\": module \"%s\" claims it, and this declaration is not a module member",
		ZSTR_VAL(name), module ? ZSTR_VAL(module) : "?");
}

/* PHP Modules: at the end of preloading, declare every inline module member still pending, so
 * it is preloaded: preload_link() can link a class left unlinked, but not load what it needs.
 * A member that can't be declared now (its parent was not preloaded) is left to it, which
 * reports it. */
ZEND_API void zend_module_preload_bind_pending_classes(void)
{
	if (!EG(module_pending_classes)) {
		return;
	}
	zend_array *names = zend_array_dup(EG(module_pending_classes));
	zend_string *lc;
	ZEND_HASH_MAP_FOREACH_STR_KEY(names, lc) {
		zend_lookup_class(lc);
		if (EG(exception)) {
			zend_clear_exception();
		}
	} ZEND_HASH_FOREACH_END();
	zend_array_destroy(names);
}

/* PHP Modules: registering constant `name` (hash key `key`: its namespace lowercased) that a
 * loaded module claims, other than as that module's constant, is an error: the name is the
 * module's. An attributed module constant is registered as a plain one and then adopted by the
 * ZEND_DECLARE_MODULE_CONST right after it (see zend_compile_const_decl()): not a clash. */
ZEND_API void zend_module_check_const_clash(zend_string *key, const zend_string *name)
{
	const char *bs = zend_memrchr(ZSTR_VAL(key), '\\', ZSTR_LEN(key));
	if (!bs) {
		return;
	}
	zend_php_module *mod = zend_hash_str_find_ptr(EG(module_registry), ZSTR_VAL(key), bs - ZSTR_VAL(key));
	if (!mod) {
		return;
	}
	zend_string *ckey = zend_string_concat2(ZSTR_VAL(key), ZSTR_LEN(key), "=", 1);
	bool claimed = zend_hash_exists(&mod->members, ckey);
	zend_string_release(ckey);
	if (!claimed) {
		return;
	}
	const zend_execute_data *ex = EG(current_execute_data);
	if (ex && ex->func && ZEND_USER_CODE(ex->func->type) && ex->opline
	 && ex->opline->opcode == ZEND_DECLARE_ATTRIBUTED_CONST
	 && ex->opline + 1 < ex->func->op_array.opcodes + ex->func->op_array.last
	 && (ex->opline + 1)->opcode == ZEND_DECLARE_MODULE_CONST
	 && (ex->opline + 1)->op2_type == IS_UNUSED) {
		return;
	}
	zend_error_noreturn(E_COMPILE_ERROR,
		"Cannot declare \"%s\": module \"%s\" claims it, and this declaration is not a module member",
		ZSTR_VAL(name), ZSTR_VAL(mod->name));
}

/* PHP Modules: a constant module `mod` claims that already exists, and isn't the module's own,
 * is an error: the name is the module's. */
static void zend_module_check_claimed_consts_free(const zend_php_module *mod)
{
	zend_string *mkey;
	ZEND_HASH_MAP_FOREACH_STR_KEY(&mod->members, mkey) {
		if (!mkey || ZSTR_LEN(mkey) < 2 || ZSTR_VAL(mkey)[ZSTR_LEN(mkey) - 1] != '=') {
			continue;
		}
		zend_constant *c = zend_hash_str_find_ptr(EG(zend_constants), ZSTR_VAL(mkey), ZSTR_LEN(mkey) - 1);
		if (c && !(ZEND_CONSTANT_FLAGS(c) & CONST_MODULE_ANY)) {
			zend_error_noreturn(E_COMPILE_ERROR,
				"Claimed symbol \"%s\" exists, but is not a module member", ZSTR_VAL(c->name));
		}
	} ZEND_HASH_FOREACH_END();
}

ZEND_API void zend_module_check_claims_free(zend_string *lc_module)
{
	const zend_php_module *mod = EG(module_registry) ? zend_hash_find_ptr(EG(module_registry), lc_module) : NULL;
	if (mod) {
		zend_module_check_claimed_consts_free(mod);
	}
}

/* PHP Modules: declare every pending inline member of module `bce` (for listings). */
ZEND_API void zend_module_bind_pending_classes_of(const zend_class_entry *bce)
{
	if (!EG(module_pending_classes)) {
		return;
	}
	zend_string *lc_module = zend_string_tolower(bce->name);
	zend_array *names = zend_new_array(0);
	zval *val;
	ZEND_HASH_MAP_FOREACH_VAL(EG(module_pending_classes), val) {
		zval *slot = zend_hash_find(EG(class_table), Z_STR_P(val));
		const zend_class_entry *m = slot ? Z_PTR_P(slot) : NULL;
		if (m && m->module_len == ZSTR_LEN(lc_module)
		 && zend_binary_strncasecmp(ZSTR_VAL(m->name), m->module_len, ZSTR_VAL(lc_module),
				ZSTR_LEN(lc_module), ZSTR_LEN(lc_module)) == 0) {
			zval n;
			ZVAL_STR_COPY(&n, m->name);
			zend_hash_next_index_insert_new(names, &n);
		}
	} ZEND_HASH_FOREACH_END();
	ZEND_HASH_FOREACH_VAL(names, val) {
		zend_lookup_class(Z_STR_P(val));
		if (EG(exception)) {
			break;
		}
	} ZEND_HASH_FOREACH_END();
	zend_array_destroy(names);
	zend_string_release(lc_module);
}

static zend_class_entry *zend_module_autoload_miss(zend_string *name, zend_string *lc_name)
{
	const char *v = ZSTR_VAL(lc_name);
	/* `name` keeps its case for the autoloader; it may carry a leading "\" lc_name dropped */
	const char *nv = ZSTR_VAL(name) + (ZSTR_VAL(name)[0] == '\\');
	zend_class_entry *result = NULL;
	for (const char *bs = zend_memrchr(v, '\\', ZSTR_LEN(lc_name)); bs;
			bs = zend_memrchr(v, '\\', (size_t) (bs - v))) {
		size_t plen = (size_t) (bs - v);
		zend_class_entry *pce = zend_hash_str_find_ptr(EG(class_table), v, plen);
		if (!pce) {
			if ((EG(module_probe_misses) && zend_hash_str_exists(EG(module_probe_misses), v, plen))
			 || zend_hash_str_exists(&EG(autoload_current_classnames), v, plen)) {
				continue;
			}
			/* (each prefix is tried here, so its own lookup doesn't probe) */
			zend_string *prefix = zend_string_init(nv, plen, 0);
			pce = zend_lookup_class_ex(prefix, NULL, ZEND_FETCH_CLASS_NO_MODULE_PROBE);
			zend_string_release_ex(prefix, 0);
			if (EG(exception)) {
				break;
			}
			if (!pce) {
				if (!EG(module_probe_misses)) {
					EG(module_probe_misses) = emalloc(sizeof(HashTable));
					zend_hash_init(EG(module_probe_misses), 8, NULL, NULL, 0);
				}
				zend_hash_str_add_empty_element(EG(module_probe_misses), v, plen);
				continue;
			}
			zend_class_entry *ce = zend_hash_find_ptr(EG(class_table), lc_name);
			if (!ce) {
				/* an inline member of the definition just loaded */
				ce = zend_module_bind_pending_class(lc_name);
				if (EG(exception)) {
					break;
				}
			}
			if (ce) {
				result = ce;
				break;
			}
		}
		zend_php_module *mod = (pce->ce_flags2 & ZEND_ACC2_MODULE) ? zend_lookup_module_str(v, plen) : NULL;
		if (mod) {
			zend_string *canonical = zend_hash_find_ptr(&mod->member_names, lc_name);
			if (canonical) {
				zend_class_entry *ce = zend_lookup_class(canonical);
				if (ce) {
					zend_class_entry *alias = zend_hash_find_ptr(EG(class_table), lc_name);
					result = alias ? alias : ce;
				}
			}
		}
		break;   /* the nearest existing class decides: a module, or no module here */
	}
	return result;
}

ZEND_API zend_class_entry *zend_lookup_class_ex(zend_string *name, zend_string *key, uint32_t flags) /* {{{ */
{
	zend_class_entry *ce = NULL;
	zend_string *lc_name;
	zend_string *autoload_name;
	uint32_t ce_cache = 0;

	if (ZSTR_HAS_CE_CACHE(name) && ZSTR_VALID_CE_CACHE(name)) {
		ce_cache = GC_REFCOUNT(name);
		ce = GET_CE_CACHE(ce_cache);
		if (EXPECTED(ce)) {
			return ce;
		}
	}

	if (key) {
		lc_name = key;
	} else {
		if (!ZSTR_LEN(name)) {
			return NULL;
		}

		if (ZSTR_VAL(name)[0] == '\\') {
			if (ZSTR_LEN(name) == 1) {
				/* A lone namespace separator names no class, e.g. is_callable('\::method'). */
				return NULL;
			}
			lc_name = zend_string_alloc(ZSTR_LEN(name) - 1, 0);
			zend_str_tolower_copy(ZSTR_VAL(lc_name), ZSTR_VAL(name) + 1, ZSTR_LEN(name) - 1);
		} else {
			lc_name = zend_string_tolower(name);
		}
	}

	ce = zend_hash_find_ptr(EG(class_table), lc_name);
	if (ce) {
		if (!key) {
			zend_string_release_ex(lc_name, 0);
		}
		if (UNEXPECTED(!(ce->ce_flags & ZEND_ACC_LINKED))) {
			if ((flags & ZEND_FETCH_CLASS_ALLOW_UNLINKED) ||
				((flags & ZEND_FETCH_CLASS_ALLOW_NEARLY_LINKED) &&
					(ce->ce_flags & ZEND_ACC_NEARLY_LINKED))) {
				if (!CG(unlinked_uses)) {
					ALLOC_HASHTABLE(CG(unlinked_uses));
					zend_hash_init(CG(unlinked_uses), 0, NULL, NULL, 0);
				}
				zend_hash_index_add_empty_element(CG(unlinked_uses), (zend_ulong)(uintptr_t)ce);
				return ce;
			}
			return NULL;
		}
		/* Don't populate CE_CACHE for mutable classes during compilation.
		 * The class may be freed while persisting. */
		if (ce_cache &&
				(!CG(in_compilation) || (ce->ce_flags & ZEND_ACC_IMMUTABLE))) {
			SET_CE_CACHE(ce_cache, ce);
		}
		return ce;
	}

	/* The compiler is not-reentrant. Make sure we autoload only during run-time. */
	if ((flags & ZEND_FETCH_CLASS_NO_AUTOLOAD) || zend_is_compiling()) {
		if (!key) {
			zend_string_release_ex(lc_name, 0);
		}
		return NULL;
	}

	/* PHP Modules: an inline member of a loaded module definition is declared on its first
	 * lookup, without the autoloader. While it is being declared it is not found (as for a
	 * class being autoloaded). */
	if (UNEXPECTED(EG(module_pending_classes))
	 && zend_hash_exists(EG(module_pending_classes), lc_name)) {
		ce = NULL;
		if (zend_hash_add_empty_element(&EG(autoload_current_classnames), lc_name)) {
			ce = zend_module_bind_pending_class(lc_name);
			zend_hash_del(&EG(autoload_current_classnames), lc_name);
		}
		if (!key) {
			zend_string_release_ex(lc_name, 0);
		}
		if (ce && ce_cache) {
			SET_CE_CACHE(ce_cache, ce);
		}
		return ce;
	}

	if (!zend_autoload) {
		if (!key) {
			zend_string_release_ex(lc_name, 0);
		}
		return NULL;
	}

	/* Verify class name before passing it to the autoloader. */
	if (!key && !ZSTR_HAS_CE_CACHE(name) && !zend_is_valid_class_name(name)) {
		zend_string_release_ex(lc_name, 0);
		return NULL;
	}

	if (zend_hash_add_empty_element(&EG(autoload_current_classnames), lc_name) == NULL) {
		if (!key) {
			zend_string_release_ex(lc_name, 0);
		}
		return NULL;
	}

	if (ZSTR_VAL(name)[0] == '\\') {
		autoload_name = zend_string_init(ZSTR_VAL(name) + 1, ZSTR_LEN(name) - 1, 0);
	} else {
		autoload_name = zend_string_copy(name);
	}

	zend_string *previous_filename = EG(filename_override);
	zend_long previous_lineno = EG(lineno_override);
	EG(filename_override) = NULL;
	EG(lineno_override) = -1;
	ce = zend_autoload(autoload_name, lc_name);
	EG(filename_override) = previous_filename;
	EG(lineno_override) = previous_lineno;

	zend_string_release_ex(autoload_name, 0);
	/* PHP Modules: a module member without a file of its own (see above). */
	if (!ce && !EG(exception) && !(flags & ZEND_FETCH_CLASS_NO_MODULE_PROBE)
	 && memchr(ZSTR_VAL(lc_name), '\\', ZSTR_LEN(lc_name))) {
		ce = zend_module_autoload_miss(name, lc_name);
	}
	zend_hash_del(&EG(autoload_current_classnames), lc_name);

	if (!key) {
		zend_string_release_ex(lc_name, 0);
	}
	if (ce) {
		ZEND_ASSERT(!CG(in_compilation));
		if (ce_cache) {
			SET_CE_CACHE(ce_cache, ce);
		}
	}
	return ce;
}
/* }}} */

ZEND_API zend_class_entry *zend_lookup_class(zend_string *name) /* {{{ */
{
	return zend_lookup_class_ex(name, NULL, 0);
}
/* }}} */

ZEND_API zend_class_entry *zend_get_called_scope(const zend_execute_data *ex) /* {{{ */
{
	while (ex) {
		if (Z_TYPE(ex->This) == IS_OBJECT) {
			return Z_OBJCE(ex->This);
		} else if (Z_CE(ex->This)) {
			return Z_CE(ex->This);
		} else if (ex->func) {
			if (ex->func->type != ZEND_INTERNAL_FUNCTION || ex->func->common.scope) {
				return NULL;
			}
		}
		ex = ex->prev_execute_data;
	}
	return NULL;
}
/* }}} */

ZEND_API zend_object *zend_get_this_object(const zend_execute_data *ex) /* {{{ */
{
	while (ex) {
		if (Z_TYPE(ex->This) == IS_OBJECT) {
			return Z_OBJ(ex->This);
		} else if (ex->func) {
			if (ex->func->type != ZEND_INTERNAL_FUNCTION || ex->func->common.scope) {
				return NULL;
			}
		}
		ex = ex->prev_execute_data;
	}
	return NULL;
}
/* }}} */

ZEND_API zend_result zend_eval_stringl(const char *str, size_t str_len, zval *retval_ptr, const char *string_name) /* {{{ */
{
	zend_op_array *new_op_array;
	uint32_t original_compiler_options;
	zend_result retval;
	zend_string *code_str;

	if (retval_ptr) {
		code_str = zend_string_concat3(
			"return ", sizeof("return ")-1, str, str_len, ";", sizeof(";")-1);
	} else {
		code_str = zend_string_init(str, str_len, 0);
	}

	/*printf("Evaluating '%s'\n", pv.value.str.val);*/

	original_compiler_options = CG(compiler_options);
	CG(compiler_options) = ZEND_COMPILE_DEFAULT_FOR_EVAL;
	new_op_array = zend_compile_string(code_str, string_name, ZEND_COMPILE_POSITION_AFTER_OPEN_TAG);
	CG(compiler_options) = original_compiler_options;

	if (new_op_array) {
		zval local_retval;

		EG(no_extensions)=1;

		new_op_array->scope = zend_get_executed_scope();

		zend_try {
			ZVAL_UNDEF(&local_retval);
			zend_execute(new_op_array, &local_retval);
		} zend_catch {
			destroy_op_array(new_op_array);
			efree_size(new_op_array, sizeof(zend_op_array));
			zend_bailout();
		} zend_end_try();

		if (Z_TYPE(local_retval) != IS_UNDEF) {
			if (retval_ptr) {
				ZVAL_COPY_VALUE(retval_ptr, &local_retval);
			} else {
				zval_ptr_dtor(&local_retval);
			}
		} else {
			if (retval_ptr) {
				ZVAL_NULL(retval_ptr);
			}
		}

		EG(no_extensions)=0;
		zend_destroy_static_vars(new_op_array);
		destroy_op_array(new_op_array);
		efree_size(new_op_array, sizeof(zend_op_array));
		retval = SUCCESS;
	} else {
		retval = FAILURE;
	}
	zend_string_release(code_str);
	return retval;
}
/* }}} */

ZEND_API zend_result zend_eval_string(const char *str, zval *retval_ptr, const char *string_name) /* {{{ */
{
	return zend_eval_stringl(str, strlen(str), retval_ptr, string_name);
}
/* }}} */

ZEND_API zend_result zend_eval_stringl_ex(const char *str, size_t str_len, zval *retval_ptr, const char *string_name, bool handle_exceptions) /* {{{ */
{
	zend_result result;

	result = zend_eval_stringl(str, str_len, retval_ptr, string_name);
	if (handle_exceptions && EG(exception)) {
		result = zend_exception_error(EG(exception), E_ERROR);
	}
	return result;
}
/* }}} */

ZEND_API zend_result zend_eval_string_ex(const char *str, zval *retval_ptr, const char *string_name, bool handle_exceptions) /* {{{ */
{
	return zend_eval_stringl_ex(str, strlen(str), retval_ptr, string_name, handle_exceptions);
}
/* }}} */

static void zend_set_timeout_ex(zend_long seconds, bool reset_signals);

ZEND_NORETURN ZEND_API void ZEND_FASTCALL zend_timeout(void) /* {{{ */
{
#if defined(PHP_WIN32)
# ifndef ZTS
	/* No action is needed if we're timed out because zero seconds are
	   just ignored. Also, the hard timeout needs to be respected. If the
	   timer is not restarted properly, it could hang in the shutdown
	   function. */
	if (EG(hard_timeout) > 0) {
		atomic_store(&EG(timed_out), false);
		zend_set_timeout_ex(EG(hard_timeout), true);
		/* XXX Abused, introduce an additional flag if the value needs to be kept. */
		EG(hard_timeout) = 0;
	}
# endif
#else
	atomic_store(&EG(timed_out), false);
	zend_set_timeout_ex(0, true);
#endif

	zend_error_noreturn(E_ERROR, "Maximum execution time of " ZEND_LONG_FMT " second%s exceeded", EG(timeout_seconds), EG(timeout_seconds) == 1 ? "" : "s");
}
/* }}} */

#ifndef ZEND_WIN32
# ifdef ZEND_MAX_EXECUTION_TIMERS
static void zend_timeout_handler(int dummy, siginfo_t *si, void *uc) /* {{{ */
{
#ifdef ZTS
	if (!tsrm_is_managed_thread()) {
		fprintf(stderr, "zend_timeout_handler() called in a thread not managed by PHP. The expected signal handler will not be called. This is probably a bug.\n");

		return;
	}
#endif

	if (si->si_value.sival_ptr != &EG(max_execution_timer_timer)) {
#ifdef MAX_EXECUTION_TIMERS_DEBUG
		fprintf(stderr, "Executing previous handler (if set) for unexpected signal SIGRTMIN received on thread %d\n", (pid_t) syscall(SYS_gettid));
#endif

		if (EG(oldact).sa_sigaction) {
			EG(oldact).sa_sigaction(dummy, si, uc);

			return;
		}
		if (EG(oldact).sa_handler) EG(oldact).sa_handler(dummy);

		return;
	}
# else
static void zend_timeout_handler(int dummy) /* {{{ */
{
# endif
#ifdef ZTS
	if (!tsrm_is_managed_thread()) {
		fprintf(stderr, "zend_timeout_handler() called in a thread not managed by PHP. The expected signal handler will not be called. This is probably a bug.\n");

		return;
	}
#else
	if (atomic_load(&EG(timed_out))) {
		/* Die on hard timeout */
		const char *error_filename = NULL;
		uint32_t error_lineno = 0;
		char log_buffer[2048];
		int output_len = 0;

		if (zend_is_compiling()) {
			error_filename = ZSTR_VAL(zend_get_compiled_filename());
			error_lineno = zend_get_compiled_lineno();
		} else if (zend_is_executing()) {
			error_filename = zend_get_executed_filename();
			if (error_filename[0] == '[') { /* [no active file] */
				error_filename = NULL;
				error_lineno = 0;
			} else {
				error_lineno = zend_get_executed_lineno();
			}
		}
		if (!error_filename) {
			error_filename = "Unknown";
		}

		output_len = snprintf(log_buffer, sizeof(log_buffer), "\nFatal error: Maximum execution time of " ZEND_LONG_FMT "+" ZEND_LONG_FMT " seconds exceeded (terminated) in %s on line %d\n", EG(timeout_seconds), EG(hard_timeout), error_filename, error_lineno);
		if (output_len > 0) {
			zend_quiet_write(2, log_buffer, MIN(output_len, sizeof(log_buffer)));
		}
		_exit(124);
	}
#endif

	if (zend_on_timeout) {
		zend_on_timeout(EG(timeout_seconds));
	}

	atomic_store(&EG(timed_out), true);
	atomic_store(&EG(vm_interrupt), true);

#ifndef ZTS
	if (EG(hard_timeout) > 0) {
		/* Set hard timeout */
		zend_set_timeout_ex(EG(hard_timeout), true);
	}
#endif
}
/* }}} */
#endif

#ifdef ZEND_WIN32
VOID CALLBACK tq_timer_cb(PVOID arg, BOOLEAN timed_out)
{
	zend_executor_globals *eg;

	/* The doc states it'll be always true, however it theoretically
		could be FALSE when the thread was signaled. */
	if (!timed_out) {
		return;
	}

	eg = (zend_executor_globals *)arg;
	atomic_store(&eg->timed_out, true);
	atomic_store(&eg->vm_interrupt, true);
}
#endif

/* This one doesn't exists on QNX */
#ifndef SIGPROF
#define SIGPROF 27
#endif

static void zend_set_timeout_ex(zend_long seconds, bool reset_signals) /* {{{ */
{
#ifdef ZEND_WIN32
	zend_executor_globals *eg;

	if (!seconds) {
		return;
	}

	/* Don't use ChangeTimerQueueTimer() as it will not restart an expired
	 * timer, so we could end up with just an ignored timeout. Instead
	 * delete and recreate. */
	if (NULL != tq_timer) {
		if (!DeleteTimerQueueTimer(NULL, tq_timer, INVALID_HANDLE_VALUE)) {
			tq_timer = NULL;
			zend_error_noreturn(E_ERROR, "Could not delete queued timer");
		}
		tq_timer = NULL;
	}

	/* XXX passing NULL means the default timer queue provided by the system is used */
	eg = ZEND_MODULE_GLOBALS_BULK(executor);
	if (!CreateTimerQueueTimer(&tq_timer, NULL, (WAITORTIMERCALLBACK)tq_timer_cb, (VOID*)eg, seconds*1000, 0, WT_EXECUTEONLYONCE)) {
		tq_timer = NULL;
		zend_error_noreturn(E_ERROR, "Could not queue new timer");
	}
#elif defined(ZEND_MAX_EXECUTION_TIMERS)
	if (seconds > 0) {
		zend_max_execution_timer_settime(seconds);
	}

	if (reset_signals) {
		sigset_t sigset;
		struct sigaction act;

		act.sa_sigaction = zend_timeout_handler;
		sigemptyset(&act.sa_mask);
		act.sa_flags = SA_ONSTACK | SA_SIGINFO;
		sigaction(SIGRTMIN, &act, NULL);
		sigemptyset(&sigset);
		sigaddset(&sigset, SIGRTMIN);
		sigprocmask(SIG_UNBLOCK, &sigset, NULL);
	}
#elif defined(HAVE_SETITIMER)
	{
		struct itimerval t_r;		/* timeout requested */
		int signo;

		// Prevent EINVAL error
		if (seconds < 0 || seconds > 999999999) {
			seconds = 0;
		}

		if(seconds) {
			t_r.it_value.tv_sec = seconds;
			t_r.it_value.tv_usec = t_r.it_interval.tv_sec = t_r.it_interval.tv_usec = 0;

# if defined(__CYGWIN__) || defined(__PASE__) || (defined(__aarch64__) && defined(__APPLE__))
			// ITIMER_PROF is broken in Apple Silicon system with MacOS >= 14
			// See https://openradar.appspot.com/radar?id=5583058442911744.
			setitimer(ITIMER_REAL, &t_r, NULL);
		}
		signo = SIGALRM;
# else
			setitimer(ITIMER_PROF, &t_r, NULL);
		}
		signo = SIGPROF;
# endif

		if (reset_signals) {
# ifdef ZEND_SIGNALS
			zend_signal(signo, zend_timeout_handler);
# else
			sigset_t sigset;
#  ifdef HAVE_SIGACTION
			struct sigaction act;

			act.sa_handler = zend_timeout_handler;
			sigemptyset(&act.sa_mask);
			act.sa_flags = SA_ONSTACK | SA_RESETHAND | SA_NODEFER;
			sigaction(signo, &act, NULL);
#  else
			signal(signo, zend_timeout_handler);
#  endif /* HAVE_SIGACTION */
			sigemptyset(&sigset);
			sigaddset(&sigset, signo);
			sigprocmask(SIG_UNBLOCK, &sigset, NULL);
# endif /* ZEND_SIGNALS */
		}
	}
#endif /* HAVE_SETITIMER */
}
/* }}} */

void zend_set_timeout(zend_long seconds, bool reset_signals) /* {{{ */
{

	EG(timeout_seconds) = seconds;
	zend_set_timeout_ex(seconds, reset_signals);
	atomic_store(&EG(timed_out), false);
}
/* }}} */

void zend_unset_timeout(void) /* {{{ */
{
#ifdef ZEND_WIN32
	if (NULL != tq_timer) {
		if (!DeleteTimerQueueTimer(NULL, tq_timer, INVALID_HANDLE_VALUE)) {
			atomic_store(&EG(timed_out), false);
			tq_timer = NULL;
			zend_error_noreturn(E_ERROR, "Could not delete queued timer");
		}
		tq_timer = NULL;
	}
#elif defined(ZEND_MAX_EXECUTION_TIMERS)
	if (EG(timeout_seconds)) {
		zend_max_execution_timer_settime(0);
	}
#elif defined(HAVE_SETITIMER)
	if (EG(timeout_seconds)) {
		struct itimerval no_timeout;

		no_timeout.it_value.tv_sec = no_timeout.it_value.tv_usec = no_timeout.it_interval.tv_sec = no_timeout.it_interval.tv_usec = 0;

# if defined(__CYGWIN__) || defined(__PASE__) || (defined(__aarch64__) && defined(__APPLE__))
		setitimer(ITIMER_REAL, &no_timeout, NULL);
# else
		setitimer(ITIMER_PROF, &no_timeout, NULL);
# endif
	}
#endif
	atomic_store(&EG(timed_out), false);
}
/* }}} */

static ZEND_COLD void report_class_fetch_error(const zend_string *class_name, uint32_t fetch_type)
{
	if (fetch_type & ZEND_FETCH_CLASS_SILENT) {
		return;
	}

	if (EG(exception)) {
		if (!(fetch_type & ZEND_FETCH_CLASS_EXCEPTION)) {
			zend_exception_uncaught_error("During class fetch");
		}
		return;
	}

	if ((fetch_type & ZEND_FETCH_CLASS_MASK) == ZEND_FETCH_CLASS_INTERFACE) {
		zend_throw_or_error(fetch_type, NULL, "Interface \"%pS\" not found", class_name);
	} else if ((fetch_type & ZEND_FETCH_CLASS_MASK) == ZEND_FETCH_CLASS_TRAIT) {
		zend_throw_or_error(fetch_type, NULL, "Trait \"%pS\" not found", class_name);
	} else {
		zend_throw_or_error(fetch_type, NULL, "Class \"%pS\" not found", class_name);
	}
}

ZEND_API bool zend_module_runtime_access_denied(const zend_class_entry *ce);

zend_class_entry *zend_fetch_class(zend_string *class_name, uint32_t fetch_type) /* {{{ */
{
	zend_class_entry *ce, *scope;
	uint32_t fetch_sub_type = fetch_type & ZEND_FETCH_CLASS_MASK;

check_fetch_type:
	switch (fetch_sub_type) {
		case ZEND_FETCH_CLASS_SELF:
			scope = zend_get_executed_scope();
			if (UNEXPECTED(!scope)) {
				zend_throw_or_error(fetch_type, NULL, "Cannot access \"self\" when no class scope is active");
			}
			return scope;
		case ZEND_FETCH_CLASS_PARENT:
			scope = zend_get_executed_scope();
			if (UNEXPECTED(!scope)) {
				zend_throw_or_error(fetch_type, NULL, "Cannot access \"parent\" when no class scope is active");
				return NULL;
			}
			if (UNEXPECTED(!scope->parent)) {
				zend_throw_or_error(fetch_type, NULL, "Cannot access \"parent\" when current class scope has no parent");
			}
			return scope->parent;
		case ZEND_FETCH_CLASS_STATIC:
			ce = zend_get_called_scope(EG(current_execute_data));
			if (UNEXPECTED(!ce)) {
				zend_throw_or_error(fetch_type, NULL, "Cannot access \"static\" when no class scope is active");
				return NULL;
			}
			return ce;
		case ZEND_FETCH_CLASS_AUTO: {
				fetch_sub_type = zend_get_class_fetch_type(class_name);
				if (UNEXPECTED(fetch_sub_type != ZEND_FETCH_CLASS_DEFAULT)) {
					goto check_fetch_type;
				}
			}
			break;
	}

	ce = zend_lookup_class_ex(class_name, NULL, fetch_type);
	if (!ce) {
		report_class_fetch_error(class_name, fetch_type);
		return NULL;
	}
	/* PHP Modules: the boundary gates *use* of an internal type (new/extends/…), not
	 * identity. A SILENT fetch must resolve-or-return-NULL without throwing — it backs
	 * identity/observation (e.g. a dynamic `$obj instanceof $name`), which sees through
	 * exactly as a literal `instanceof` and `is_a()` do. Skip the gate for SILENT. */
	if (!(fetch_type & ZEND_FETCH_CLASS_SILENT)
	 && ZEND_MODULE_CE_DENIED(ce)) {
		zend_throw_module_access_error_ex(ce, class_name);
		return NULL;
	}
	return ce;
}
/* }}} */

zend_class_entry *zend_fetch_class_with_scope(
		zend_string *class_name, uint32_t fetch_type, zend_class_entry *scope)
{
	zend_class_entry *ce;
	switch (fetch_type & ZEND_FETCH_CLASS_MASK) {
		case ZEND_FETCH_CLASS_SELF:
			if (UNEXPECTED(!scope)) {
				zend_throw_or_error(fetch_type, NULL, "Cannot access \"self\" when no class scope is active");
			}
			return scope;
		case ZEND_FETCH_CLASS_PARENT:
			if (UNEXPECTED(!scope)) {
				zend_throw_or_error(fetch_type, NULL, "Cannot access \"parent\" when no class scope is active");
				return NULL;
			}
			if (UNEXPECTED(!scope->parent)) {
				zend_throw_or_error(fetch_type, NULL, "Cannot access \"parent\" when current class scope has no parent");
			}
			return scope->parent;
		case 0:
			break;
		/* Other fetch types are not supported by this function. */
		default: ZEND_UNREACHABLE();
	}

	ce = zend_lookup_class_ex(class_name, NULL, fetch_type);
	if (!ce) {
		report_class_fetch_error(class_name, fetch_type);
		return NULL;
	}
	/* PHP Modules: the boundary gates *use* of an internal type (new/extends/…), not
	 * identity. A SILENT fetch must resolve-or-return-NULL without throwing — it backs
	 * identity/observation (e.g. a dynamic `$obj instanceof $name`), which sees through
	 * exactly as a literal `instanceof` and `is_a()` do. Skip the gate for SILENT. */
	if (!(fetch_type & ZEND_FETCH_CLASS_SILENT)
	 && ZEND_MODULE_CE_DENIED(ce)) {
		zend_throw_module_access_error_ex(ce, class_name);
		return NULL;
	}
	return ce;
}

/* PHP Modules: at runtime, deny access to a module's internal member unless the
 * currently-executing code belongs to the same module. The "current module" is
 * the "<module>::" prefix of the executing function's class scope name. This
 * closes the cases the compile-time static check cannot see: members resolved
 * via autoload, and dynamic ("new $name") references. */
/* `remember`: false for a compile-time caller, whose class entries may be temporary. */
static bool zend_module_member_is_internal_ex(const zend_class_entry *ce, bool remember)
{
	/* A top-level module has no container and is public. A member class -- or a nested
	 * module's backing class, whose visibility its container decides -- is what its
	 * container's definition claims. */
	if (!ce->module_len) {
		return false;
	}
	if (!remember) {
		return zend_module_claims_internal(
			zend_lookup_module_str(ZSTR_VAL(ce->name), ce->module_len), ce->name, ZEND_MODULE_KIND_CLASS);
	}
	return zend_module_member_claims_internal(ce, ce->name, ZSTR_VAL(ce->name), ce->module_len,
		ZEND_MODULE_KIND_CLASS);
}

ZEND_API bool zend_module_member_is_internal(const zend_class_entry *ce)
{
	return zend_module_member_is_internal_ex(ce, true);
}

/* PHP Modules: report a denied runtime access. The containment walk denies at the
 * OUTERMOST boundary the accessor may not cross, which is not necessarily the leaf: a
 * public member of an internal nested module is denied because the nested module is
 * internal. Name the boundary that actually denied, so the message does not claim a
 * public member is internal. `display` is the name as written (it may be an ordinary
 * or member alias); the walk runs over the canonical ce->name. */
/* PHP Modules: the outermost NESTED module, among module (mod,mlen) and the modules it is
 * nested in, that the running code may not cross into -- or NULL. A top-level module has no
 * container and is always crossable. */
static ZEND_COLD const zend_class_entry *zend_module_outermost_denied_nested(const char *mod, size_t mlen)
{
	const zend_class_entry *chain[64];
	int n = 0;
	const zend_class_entry *mce = zend_hash_str_find_ptr_lc(EG(class_table), mod, mlen);
	while (mce && (mce->ce_flags2 & ZEND_ACC2_MODULE) && mce->module_len && n < 64) {
		chain[n++] = mce;
		mce = zend_hash_str_find_ptr_lc(EG(class_table), mod, mce->module_len);
	}
	while (n-- > 0) {
		if (zend_module_runtime_access_denied(chain[n])) {
			return chain[n];
		}
	}
	return NULL;
}

ZEND_API ZEND_COLD void zend_throw_module_access_error_ex(const zend_class_entry *ce, const zend_string *display)
{
	/* The walk denies at the OUTERMOST boundary the accessor may not cross: a public member
	 * of an internal nested module is denied because that module is internal. */
	const zend_class_entry *mce = ce->module_len
		? zend_module_outermost_denied_nested(ZSTR_VAL(ce->name), ce->module_len) : NULL;
	if (mce) {
		zend_throw_error(NULL,
			"Cannot access \"%s\": module \"%s\" is internal to its parent module",
			ZSTR_VAL(display), ZSTR_VAL(mce->name));
		return;
	}
	zend_throw_error(NULL,
		"Cannot access internal module member \"%s\" from outside its module", ZSTR_VAL(display));
}

/* PHP Modules: report a denied module-function call. Like the class variant, a PUBLIC
 * function of an INTERNAL nested module is denied by that module, so name it. */
ZEND_API ZEND_COLD void zend_throw_module_function_access_error(const zend_function *fn)
{
	const char *mod;
	size_t mlen;
	if (!zend_module_function_is_internal(fn) && zend_module_function_owner_prefix(fn, &mod, &mlen)) {
		const zend_class_entry *mce = zend_module_outermost_denied_nested(mod, mlen);
		if (mce) {
			zend_throw_error(NULL,
				"Cannot call %s(): module \"%s\" is internal to its parent module",
				ZSTR_VAL(fn->common.function_name), ZSTR_VAL(mce->name));
			return;
		}
	}
	zend_throw_error(NULL,
		"Cannot call internal module function %s() from outside its module",
		ZSTR_VAL(fn->common.function_name));
}

ZEND_API ZEND_COLD void zend_throw_module_access_error(const zend_class_entry *ce)
{
	zend_throw_module_access_error_ex(ce, ce->name);
}

/* PHP Modules: verify a deferred function's DECLARED return type names only publicly
 * reachable types.
 *
 * This inspects the declaration -- arg_info[-1] -- and nothing else. It never looks at the
 * value being returned: escaping an internal instance is legal, and the value's own type is
 * verified separately. The two must not be conflated.
 *
 * Reached only for functions carrying ZEND_ACC2_FN_PUBLICATION_UNVERIFIED (from
 * ZEND_MODULE_VERIFY_DECL), i.e. a public method of a public module member whose return type
 * was a bare name that missed the roster at compile time. Resolving the name to a class entry is what settles the ambiguity the
 * compiler could not: an unclaimed member carries module membership, an ordinary class in a
 * matching namespace does not. */
/* PHP Modules: who can reach `ce` by name. False: anyone. True: only the module named by the
 * first *owner_len bytes of ce->name, and the modules nested in it. Walks up from the leaf, so
 * the first internal link is the deepest -- the narrowest scope. */
static bool zend_module_class_reach(const zend_class_entry *ce, size_t *owner_len)
{
	if (!(ce->ce_flags2 & (ZEND_ACC2_MODULE_MEMBER | ZEND_ACC2_MODULE)) || !ce->module_len) {
		return false;
	}
	const char *val = ZSTR_VAL(ce->name);
	const zend_class_entry *child = ce;
	for (;;) {
		if (zend_module_member_is_internal(child)) {
			*owner_len = child->module_len;
			return true;
		}
		size_t container_len = child->module_len;
		if (!container_len || !(child->ce_flags2 & ZEND_ACC2_MODULE_NESTED)) {
			return false;
		}
		child = zend_hash_str_find_ptr_lc(EG(class_table), val, container_len);
		if (!child || !child->module_len) {
			return false;
		}
	}
}

/* PHP Modules: the reach of a function: a method's is its class's; a module function's is
 * its module (internal) or its module's reach (public). */
static bool zend_module_function_reach(const zend_function *fn, const char **val, size_t *owner_len)
{
	if (fn->common.scope) {
		*val = ZSTR_VAL(fn->common.scope->name);
		return zend_module_class_reach(fn->common.scope, owner_len);
	}
	const char *mod;
	size_t mlen;
	if (!zend_module_function_owner_prefix(fn, &mod, &mlen)) {
		return false;
	}
	*val = mod;
	if (zend_module_function_is_internal(fn)) {
		*owner_len = mlen;
		return true;
	}
	const zend_class_entry *bce = zend_hash_str_find_ptr_lc(EG(class_table), mod, mlen);
	return bce && zend_module_class_reach(bce, owner_len);
}

/* PHP Modules: may a signature whose declaration is reachable from (dval, dlen) -- (NULL, 0):
 * from anywhere -- name `tce`? Only if everything that reaches the declaration reaches it. */
static zend_always_inline bool zend_module_type_less_visible(
		const zend_class_entry *tce, const char *dval, size_t dlen)
{
	return zend_module_access_denied_from(tce, dlen ? dval : NULL, dlen, NULL, false, NULL);
}

/* Returns true when the pass is final: every named type resolved (classes are never
 * undeclared), so the caller need not check again. */
ZEND_API bool zend_module_verify_declared_return(const zend_function *fn)
{
	const zend_arg_info *ret_info = fn->common.arg_info - 1;
	const zend_type *single_type;
	bool final = true;

	/* Judged against the declaration's own reach, now that its visibility is resolved. */
	const char *dval = NULL;
	size_t dlen = 0;
	if (!zend_module_function_reach(fn, &dval, &dlen)) {
		dlen = 0;
	}

	ZEND_TYPE_FOREACH(ret_info->type, single_type) {
		if (!ZEND_TYPE_HAS_NAME(*single_type)) {
			continue;
		}
		zend_string *tname = ZEND_TYPE_NAME(*single_type);
		zend_class_entry *ce = zend_lookup_class(tname);
		if (!ce) {
			final = false;
			continue;                      /* unresolvable -- not ours to report */
		}
		/* Walks each boundary, so a public member of an internal nested module is caught too. */
		if (zend_module_type_less_visible(ce, dval, dlen)) {
			if (!dlen) {
				zend_throw_error(NULL,
					"the return type of %s%s%s() references \"%s\", which is not reachable from "
					"outside the module: a module's public surface may not expose internal or "
					"unclaimed types (declare a public supertype instead)",
					fn->common.scope ? ZSTR_VAL(fn->common.scope->name) : "",
					fn->common.scope ? "::" : "",
					ZSTR_VAL(fn->common.function_name), ZSTR_VAL(ce->name));
			} else {
				zend_throw_error(NULL,
					"the return type of %s%s%s() references \"%s\", which is less visible than %s%s "
					"(declare a public supertype instead)",
					fn->common.scope ? ZSTR_VAL(fn->common.scope->name) : "",
					fn->common.scope ? "::" : "",
					ZSTR_VAL(fn->common.function_name), ZSTR_VAL(ce->name),
					fn->common.scope ? ZSTR_VAL(fn->common.scope->name) : ZSTR_VAL(fn->common.function_name),
					fn->common.scope ? "" : "()");
			}
			return false;
		}
	} ZEND_TYPE_FOREACH_END();

	return final && !EG(exception);
}

/* PHP Modules: verify the public property types of `ce` that the compiler could not decide
 * (ZEND_ACC2_PROPS_UNVERIFIED), on the class's first use in a request. Like the deferred
 * return check, it inspects the declaration only: a public property of a publicly reachable
 * class may not name a type unreachable from outside its module. */
ZEND_API ZEND_COLD zend_result zend_module_verify_declared_properties(zend_class_entry *ce)
{
	size_t dlen = 0;
	if (!zend_module_class_reach(ce, &dlen)) {
		dlen = 0;
	}
	zend_property_info *prop;
	ZEND_HASH_MAP_FOREACH_PTR(&ce->properties_info, prop) {
		if ((prop->flags & (ZEND_ACC_PRIVATE | ZEND_ACC_PROTECTED | ZEND_ACC_MODULE_INTERNAL_MEMBER))
		 || !ZEND_TYPE_IS_SET(prop->type)) {
			continue;
		}
		const zend_type *single_type;
		ZEND_TYPE_FOREACH(prop->type, single_type) {
			if (!ZEND_TYPE_HAS_NAME(*single_type)) {
				continue;
			}
			zend_class_entry *tce = zend_lookup_class(ZEND_TYPE_NAME(*single_type));
			if (!tce) {
				if (EG(exception)) {
					return FAILURE;
				}
				continue;                  /* unresolvable -- not ours to report */
			}
			if (zend_module_type_less_visible(tce, ZSTR_VAL(ce->name), dlen)) {
				if (!dlen) {
					zend_throw_error(NULL,
						"the type of property %s::$%s references \"%s\", which is not reachable from "
						"outside the module: a module's public surface may not expose internal or "
						"unclaimed types (declare a public supertype instead)",
						ZSTR_VAL(prop->ce->name), ZSTR_VAL(prop->name), ZSTR_VAL(tce->name));
				} else {
					zend_throw_error(NULL,
						"the type of property %s::$%s references \"%s\", which is less visible than %s "
						"(declare a public supertype instead)",
						ZSTR_VAL(prop->ce->name), ZSTR_VAL(prop->name), ZSTR_VAL(tce->name), ZSTR_VAL(ce->name));
				}
				return FAILURE;
			}
		} ZEND_TYPE_FOREACH_END();
	} ZEND_HASH_FOREACH_END();
	return SUCCESS;
}

static bool zend_module_preloaded_rosters;

/* PHP Modules: the module registry (claims, member names) is per request, and a preloaded
 * module's definition never runs again to rebuild it. Store each module's roster on its
 * backing class, under a name no PHP code can write, and rebuild the registry from it per
 * request -- so a member loaded at runtime, and reflection, still see the claims. */
#define ZEND_MODULE_PRELOAD_ROSTER "\0roster"

ZEND_API void zend_module_preload_capture_rosters(void)
{
	if (!EG(module_registry)) {
		return;
	}
	zend_php_module *mod;
	ZEND_HASH_MAP_FOREACH_PTR(EG(module_registry), mod) {
		zend_class_entry *ce = zend_hash_find_ptr(EG(class_table), mod->lc_name);
		if (!ce || ce->type != ZEND_USER_CLASS || !(ce->ce_flags2 & ZEND_ACC2_MODULE)
		 || (ce->ce_flags & ZEND_ACC_IMMUTABLE)) {
			continue;
		}
		zend_string *rkey = zend_string_init(ZEND_MODULE_PRELOAD_ROSTER, sizeof(ZEND_MODULE_PRELOAD_ROSTER) - 1, 0);
		if (zend_hash_exists(&ce->constants_table, rkey)) {
			zend_string_release(rkey);
			continue;
		}
		/* the same encoding as the ZEND_DECLARE_MODULE roster (zend_declare_module_runtime) */
		zval roster;
		array_init(&roster);
		zend_string *key;
		void *ptr;
		ZEND_HASH_MAP_FOREACH_STR_KEY_PTR(&mod->members, key, ptr) {
			add_assoc_long_ex(&roster, ZSTR_VAL(key), ZSTR_LEN(key), (zend_long) (uintptr_t) ptr);
		} ZEND_HASH_FOREACH_END();
		ZEND_HASH_MAP_FOREACH_STR_KEY_PTR(&mod->member_handles, key, ptr) {
			zend_string *k = zend_strpprintf(0, "@%s", ZSTR_VAL(key));
			add_assoc_str_ex(&roster, ZSTR_VAL(k), ZSTR_LEN(k), zend_string_copy((zend_string *) ptr));
			zend_string_release(k);
		} ZEND_HASH_FOREACH_END();
		ZEND_HASH_MAP_FOREACH_STR_KEY_PTR(&mod->member_names, key, ptr) {
			zend_string *k = zend_strpprintf(0, "#%s", ZSTR_VAL(key));
			add_assoc_str_ex(&roster, ZSTR_VAL(k), ZSTR_LEN(k), zend_string_copy((zend_string *) ptr));
			zend_string_release(k);
		} ZEND_HASH_FOREACH_END();
		ZEND_HASH_MAP_FOREACH_STR_KEY_PTR(&mod->claim_names, key, ptr) {
			zend_string *k = zend_strpprintf(0, "!%s", ZSTR_VAL(key));
			add_assoc_str_ex(&roster, ZSTR_VAL(k), ZSTR_LEN(k), zend_string_copy((zend_string *) ptr));
			zend_string_release(k);
		} ZEND_HASH_FOREACH_END();
		zend_declare_class_constant_ex(ce, zend_new_interned_string(rkey), &roster, ZEND_ACC_PRIVATE, NULL);
		zend_module_preloaded_rosters = true;
	} ZEND_HASH_FOREACH_END();
}

/* PHP Modules: preloading keeps classes and functions but not constants, so the module
 * constants a preload script declared would be gone in every request. Before preloading
 * destroys them, each one is stored on its module's backing class (which preloading keeps) as a
 * private class constant named by the constant's full name -- unreachable as "M::..." syntax,
 * since a name with "\\" can't be written there -- and re-declared from it per request. */
static bool zend_module_preloaded_constants;

static bool zend_module_value_preloadable(const zval *v)
{
	if (Z_TYPE_P(v) == IS_OBJECT || Z_TYPE_P(v) == IS_RESOURCE || Z_TYPE_P(v) == IS_CONSTANT_AST) {
		return false;
	}
	if (Z_TYPE_P(v) == IS_ARRAY) {
		zval *e;
		ZEND_HASH_FOREACH_VAL(Z_ARRVAL_P(v), e) {
			if (!zend_module_value_preloadable(e)) {
				return false;
			}
		} ZEND_HASH_FOREACH_END();
	}
	return true;
}

ZEND_API void zend_module_preload_capture_constants(void)
{
	if (!EG(module_const_owners)) {
		return;
	}
	zend_string *name;
	void *len;
	ZEND_HASH_MAP_FOREACH_STR_KEY_PTR(EG(module_const_owners), name, len) {
		zend_string *key = zend_module_const_key(name);
		zend_constant *c = zend_hash_find_ptr(EG(zend_constants), key);
		zend_string_release(key);
		zend_class_entry *ce = zend_hash_str_find_ptr_lc(EG(class_table), ZSTR_VAL(name), (size_t) (uintptr_t) len);
		if (!c || !ce || ce->type != ZEND_USER_CLASS || !(ce->ce_flags2 & ZEND_ACC2_MODULE)
		 || (ce->ce_flags & ZEND_ACC_IMMUTABLE) || !zend_module_value_preloadable(&c->value)) {
			continue;
		}
		/* A constant directly in the module is stored like an inline one ("\\K"), and becomes
		 * the constant again on its first lookup; an inline one is already there. One in a
		 * sub-namespace keeps its full name and is re-declared every request. */
		size_t mlen = (size_t) (uintptr_t) len;
		bool direct = !memchr(ZSTR_VAL(name) + mlen + 1, '\\', ZSTR_LEN(name) - mlen - 1);
		zend_string *ckey = direct
			? zend_string_init(ZSTR_VAL(name) + mlen, ZSTR_LEN(name) - mlen, 0)
			: zend_string_copy(name);
		if (zend_hash_exists(&ce->constants_table, ckey)) {
			zend_string_release(ckey);
			continue;
		}
		zval value;
		ZVAL_COPY(&value, &c->value);
		zend_class_constant *cc = zend_declare_class_constant_ex(ce, zend_new_interned_string(ckey),
			&value, ZEND_ACC_PRIVATE, NULL);
		if (cc && c->attributes) {
			GC_TRY_ADDREF(c->attributes);
			cc->attributes = c->attributes;
		}
		zend_module_preloaded_constants = true;
	} ZEND_HASH_FOREACH_END();
}

ZEND_API void zend_module_preload_restore_constants(void)
{
	if (!zend_module_preloaded_constants && !zend_module_preloaded_rosters) {
		return;
	}
	zend_class_entry *ce;
	ZEND_HASH_MAP_FOREACH_PTR(EG(class_table), ce) {
		if (ce->type != ZEND_USER_CLASS || !(ce->ce_flags2 & ZEND_ACC2_MODULE)
		 || !(ce->ce_flags & ZEND_ACC_PRELOADED)) {
			continue;
		}
		zend_class_constant *rc = zend_hash_str_find_ptr(&ce->constants_table,
			ZEND_MODULE_PRELOAD_ROSTER, sizeof(ZEND_MODULE_PRELOAD_ROSTER) - 1);
		if (rc && Z_TYPE(rc->value) == IS_ARRAY) {
			zend_declare_module_runtime(ce->name, Z_ARRVAL(rc->value));
		}
		zend_string *cname;
		zend_class_constant *cc;
		ZEND_HASH_MAP_FOREACH_STR_KEY_PTR(&ce->constants_table, cname, cc) {
			/* (a "\\K" one is materialized on its first lookup) */
			if (ZSTR_VAL(cname)[0] == '\\' || !memchr(ZSTR_VAL(cname), '\\', ZSTR_LEN(cname))) {
				continue;
			}
			uint32_t ext = (uint32_t) ZSTR_LEN(ce->name);
			zend_constant *c = zend_declare_module_const_runtime(cname, &cc->value, ext);
			if (c && cc->attributes) {
				zend_constant_add_attributes(c, cc->attributes);
			}
		} ZEND_HASH_FOREACH_END();
	} ZEND_HASH_FOREACH_END();
}

/* PHP Modules: the containment walk, against an EXPLICIT accessor module.
 *
 * To reach a member, the accessor must cross each module boundary on the way: the member's
 * module, the module that one is nested in, and so on up to a top-level module. At each, the
 * CONTAINER decides whether it exposes its child (zend_module_member_is_internal, which for a
 * nested-module backing reads the container's registry, never a self-flag). Any boundary that
 * denies denies the access.
 *
 * `unknown_denies` selects what to do when a container is not loaded and its own container
 * cannot be established here. At runtime that doesn't arise for code being run; a
 * COMPILE-time caller must treat it as denied, because its only alternative is to bake in a
 * binding that outruns the gate entirely. */
ZEND_API bool zend_module_access_denied_from(const zend_class_entry *ce,
		const char *cval, size_t clen, const zend_class_entry *cscope,
		bool unknown_denies, const HashTable *local_classes)
{
	if (EXPECTED(!(ce->ce_flags2 & ZEND_ACC2_MODULE_MEMBER))) {
		return false;
	}

	/* Walk from the leaf up through its containers (module_len), checking every level that
	 * has a container; a top-level module has none and is always public. Any denied level
	 * denies, so the order of the walk doesn't change the result. */
	if (!ce->module_len) {
		return false;
	}
	const char *val = ZSTR_VAL(ce->name);
	const zend_class_entry *child_ce = ce;
	size_t child_len = ZSTR_LEN(ce->name);
	for (;;) {
		if (child_ce && UNEXPECTED(zend_module_member_is_internal_ex(child_ce, !unknown_denies))) {
			if (!cval
			 || !zend_module_container_allows_prefix(child_ce, cval, clen, cscope)) {
				return true;
			}
		}
		/* (child_ce is set: an unloaded container ends the walk below.) */
		size_t container_len = child_ce->module_len;
		if (!container_len) {
			return false;
		}
		/* Only a NESTED class's chain has more than one boundary: otherwise its container is
		 * a top-level module, with nothing above it to check -- skip looking it up. */
		if (!(child_ce->ce_flags2 & ZEND_ACC2_MODULE_NESTED)) {
			return false;
		}
		child_len = container_len;
		zend_string *lc = zend_string_alloc(child_len, 0);
		zend_str_tolower_copy(ZSTR_VAL(lc), val, child_len);
		/* A compile-time caller's enclosing modules may still be pending in the
		 * script's own table, not yet inserted into the live class table. */
		child_ce = local_classes ? zend_hash_find_ptr((HashTable *) local_classes, lc) : NULL;
		if (!child_ce) {
			child_ce = zend_hash_find_ptr(EG(class_table), lc);
		}
		zend_string_release(lc);
		if (!child_ce) {
			/* A container that isn't loaded: whether it has a container of its own isn't
			 * known here. At runtime that can't happen for the code being run (loading a
			 * member loads its module's definition, and with it the enclosing ones); a
			 * compile-time caller must not assume, so it denies. */
			return unknown_denies;
		}
		if (!child_ce->module_len) {
			return false;   /* top-level module: no container */
		}
	}
}

/* PHP Modules: the runtime entry point — resolve the accessor from the executing frame,
 * then run the shared walk. The accessor may be a class scope, or scope-less module code
 * (a MODULE FUNCTION or a module-born closure, e.g. `new module::C()` in a function body),
 * which records its module (op_array.module_len).
 *
 * (perf) Only a module member (or a nested module's backing class) can ever be gated.
 * ZEND_ACC2_MODULE_GATED is set at class creation for exactly those that may need the walk,
 * so this single predicted-not-taken flag test is all non-module code pays. The flag is baked
 * on the CE, so it stays correct under opcache and preload. */
ZEND_API bool zend_module_runtime_access_denied(const zend_class_entry *ce)
{
	/* Non-module classes and baked-public members of top-level modules are never denied. */
	if (EXPECTED(!(ce->ce_flags2 & ZEND_ACC2_MODULE_GATED))) {
		return false;
	}

	zend_module_accessor acc = zend_get_executed_module();
	return zend_module_access_denied_from(ce, acc.val, acc.len, acc.scope, false, NULL);
}

/* PHP Modules: the owning-module prefix of a module-owned function's name, recorded at
 * compile time as op_array.module_len: "M" of "M\f" / "M\Sub\f", "Outer\Inner" of
 * "Outer\Inner\f", and the module a closure was born in for "M\{closure:...}". */
ZEND_API bool zend_module_function_owner_prefix(const zend_function *fn, const char **prefix, size_t *prefix_len)
{
	if (!ZEND_USER_CODE(fn->type) || !fn->op_array.module_len) {
		return false;
	}
	*prefix = ZSTR_VAL(fn->common.function_name);
	*prefix_len = fn->op_array.module_len;
	return true;
}

/* PHP Modules: the accessor `fn` is: its class's module (a member method; a backing class's
 * own members), else its own module (a module function, or a closure born in a module). */
ZEND_API zend_module_accessor zend_module_accessor_of(const zend_function *fn)
{
	zend_module_accessor acc = {NULL, 0, fn ? fn->common.scope : NULL};
	if (acc.scope) {
		if (!zend_module_owner_path_of(acc.scope, &acc.val, &acc.len)) {
			acc.val = NULL;
		}
	} else if (fn && (fn->common.fn_flags2 & ZEND_ACC2_FN_MODULE_MEMBER)) {
		if (!zend_module_function_owner_prefix(fn, &acc.val, &acc.len)) {
			acc.val = NULL;
		}
	}
	return acc;
}

/* PHP Modules: the accessor running at `frame`: the nearest user frame's, skipping internal
 * frames and eval'd code outside a class, which runs as its caller (as it runs in its
 * caller's class when there is one). */
ZEND_API zend_module_accessor zend_module_accessor_at(const zend_execute_data *frame)
{
	while (frame && (!frame->func || !ZEND_USER_CODE(frame->func->common.type)
			|| (frame->func->type == ZEND_EVAL_CODE && !frame->func->common.scope))) {
		frame = frame->prev_execute_data;
	}
	return zend_module_accessor_of(frame ? frame->func : NULL);
}

/* PHP Modules: true if module function `fn` is `internal`: claimed so by its module's
 * definition, or not claimed (fails CLOSED). The twin of zend_module_member_is_internal(). */
ZEND_API bool zend_module_function_is_internal(const zend_function *fn)
{
	const char *mod;
	size_t mlen;
	if (!zend_module_function_owner_prefix(fn, &mod, &mlen)) {
		return true;
	}
	/* (keyed by the opcodes, which a closure shares with the function it was created from) */
	return zend_module_member_claims_internal(fn->op_array.opcodes, fn->common.function_name,
		mod, mlen, ZEND_MODULE_KIND_FUNCTION);
}

/* PHP Modules: true if the code running at `frame` may NOT call module function `fn`.
 * Applies the same outermost-first boundary walk as class access: an internal ancestor
 * module denies even a public leaf function; an internal leaf is denied unless the caller
 * is in its module or one nested in it. */
ZEND_API bool zend_module_function_denied_at(const zend_function *fn, const zend_execute_data *frame)
{
	uint32_t f2 = fn->common.fn_flags2;
	if (EXPECTED(!(f2 & ZEND_ACC2_FN_MODULE_MEMBER))) {
		return false;
	}

	const char *mod;
	size_t mlen;
	if (!zend_module_function_owner_prefix(fn, &mod, &mlen)) {
		return false;
	}

	/* The leaf boundary: an internal function is callable only from its module, or from a
	 * module nested beneath it (ancestor-or-self). */
	zend_module_accessor acc = zend_module_accessor_at(frame);
	if (zend_module_function_is_internal(fn)
	 && (!acc.val || !zend_module_path_covers_str(mod, mlen, acc.val, acc.len))) {
		return true;
	}

	/* Ancestor boundaries (only a nested owner has them): a public function of an internal
	 * nested module is denied at the outer boundary, exactly like a public class of an
	 * internal nested module. Each module of the chain -- the owner and the modules it is
	 * nested in -- is a crossable boundary; a top-level one has no container. */
	if (UNEXPECTED(f2 & ZEND_ACC2_FN_MODULE_NESTED)) {
		zend_class_entry *child_ce = zend_hash_str_find_ptr_lc(EG(class_table), mod, mlen);
		while (child_ce && (child_ce->ce_flags2 & ZEND_ACC2_MODULE) && child_ce->module_len) {
			if (UNEXPECTED(zend_module_member_is_internal(child_ce))
			 && (!acc.val || !zend_module_container_allows_prefix(child_ce, acc.val, acc.len, acc.scope))) {
				return true;
			}
			child_ce = zend_hash_str_find_ptr_lc(EG(class_table), mod, child_ce->module_len);
		}
	}
	return false;
}


zend_class_entry *zend_fetch_class_by_name(zend_string *class_name, zend_string *key, uint32_t fetch_type) /* {{{ */
{
	zend_class_entry *ce = zend_lookup_class_ex(class_name, key, fetch_type);
	if (!ce) {
		report_class_fetch_error(class_name, fetch_type);
		return NULL;
	}
	/* PHP Modules: the boundary gates *use* of an internal type (new/extends/implements/
	 * trait-use), not identity/observation. A SILENT fetch — `catch` — must resolve the
	 * class without throwing: catching an internal exception type from outside has to work,
	 * or a module could throw an exception no external caller can name and catch. So the
	 * gate is skipped for SILENT fetches, mirroring how `instanceof` resolves ungated.
	 * NO_MODULE_GATE skips it too: trait-use resolves the trait here but applies the
	 * boundary at the binding site against the *using class* (like extends), not the
	 * runtime scope in which the class declaration happens to execute. */
	if (!(fetch_type & (ZEND_FETCH_CLASS_SILENT | ZEND_FETCH_CLASS_NO_MODULE_GATE))
	 && ZEND_MODULE_CE_DENIED(ce)) {
		zend_throw_module_access_error_ex(ce, class_name);
		return NULL;
	}
	return ce;
}
/* }}} */

ZEND_API zend_result zend_delete_global_variable(zend_string *name) /* {{{ */
{
	return zend_hash_del_ind(&EG(symbol_table), name);
}
/* }}} */

ZEND_API zend_array *zend_rebuild_symbol_table(void) /* {{{ */
{
	zend_execute_data *ex;
	zend_array *symbol_table;

	/* Search for last called user function */
	ex = EG(current_execute_data);
	while (ex && (!ex->func || !ZEND_USER_CODE(ex->func->common.type))) {
		ex = ex->prev_execute_data;
	}
	if (!ex) {
		return NULL;
	}
	if (ZEND_CALL_INFO(ex) & ZEND_CALL_HAS_SYMBOL_TABLE) {
		return ex->symbol_table;
	}

	ZEND_ADD_CALL_FLAG(ex, ZEND_CALL_HAS_SYMBOL_TABLE);
	if (EG(symtable_cache_ptr) > EG(symtable_cache)) {
		symbol_table = ex->symbol_table = *(--EG(symtable_cache_ptr));
		if (!ex->func->op_array.last_var) {
			return symbol_table;
		}
		zend_hash_extend(symbol_table, ex->func->op_array.last_var, 0);
	} else {
		symbol_table = ex->symbol_table = zend_new_array(ex->func->op_array.last_var);
		if (!ex->func->op_array.last_var) {
			return symbol_table;
		}
		zend_hash_real_init_mixed(symbol_table);
		/*printf("Cache miss!  Initialized %x\n", EG(active_symbol_table));*/
	}
	if (EXPECTED(ex->func->op_array.last_var)) {
		zend_string **str = ex->func->op_array.vars;
		zend_string **end = str + ex->func->op_array.last_var;
		zval *var = ZEND_CALL_VAR_NUM(ex, 0);

		do {
			_zend_hash_append_ind(symbol_table, *str, var);
			str++;
			var++;
		} while (str != end);
	}
	return symbol_table;
}
/* }}} */

ZEND_API void zend_attach_symbol_table(zend_execute_data *execute_data) /* {{{ */
{
	const zend_op_array *op_array = &execute_data->func->op_array;
	HashTable *ht = execute_data->symbol_table;

	/* copy real values from symbol table into CV slots and create
	   INDIRECT references to CV in symbol table  */
	if (EXPECTED(op_array->last_var)) {
		zend_string **str = op_array->vars;
		zend_string **end = str + op_array->last_var;
		zval *var = EX_VAR_NUM(0);

		do {
			zval *zv = zend_hash_find_known_hash(ht, *str);

			if (zv) {
				if (Z_TYPE_P(zv) == IS_INDIRECT) {
					const zval *val = Z_INDIRECT_P(zv);

					ZVAL_COPY_VALUE(var, val);
				} else {
					ZVAL_COPY_VALUE(var, zv);
				}
			} else {
				ZVAL_UNDEF(var);
				zv = zend_hash_add_new(ht, *str, var);
			}
			ZVAL_INDIRECT(zv, var);
			str++;
			var++;
		} while (str != end);
	}
}
/* }}} */

ZEND_API void zend_detach_symbol_table(zend_execute_data *execute_data) /* {{{ */
{
	const zend_op_array *op_array = &execute_data->func->op_array;
	HashTable *ht = execute_data->symbol_table;

	/* copy real values from CV slots into symbol table */
	if (EXPECTED(op_array->last_var)) {
		zend_string **str = op_array->vars;
		zend_string **end = str + op_array->last_var;
		zval *var = EX_VAR_NUM(0);

		do {
			if (Z_TYPE_P(var) == IS_UNDEF) {
				zend_hash_del(ht, *str);
			} else {
				zend_hash_update(ht, *str, var);
				ZVAL_UNDEF(var);
			}
			str++;
			var++;
		} while (str != end);
	}
}
/* }}} */

ZEND_API zend_result zend_set_local_var(zend_string *name, zval *value, bool force) /* {{{ */
{
	zend_execute_data *execute_data = EG(current_execute_data);

	while (execute_data && (!execute_data->func || !ZEND_USER_CODE(execute_data->func->common.type))) {
		execute_data = execute_data->prev_execute_data;
	}

	if (execute_data) {
		if (!(EX_CALL_INFO() & ZEND_CALL_HAS_SYMBOL_TABLE)) {
			zend_ulong h = zend_string_hash_val(name);
			const zend_op_array *op_array = &execute_data->func->op_array;

			if (EXPECTED(op_array->last_var)) {
				zend_string **str = op_array->vars;
				zend_string **end = str + op_array->last_var;

				do {
					if (ZSTR_H(*str) == h &&
					    zend_string_equal_content(*str, name)) {
						zval *var = EX_VAR_NUM(str - op_array->vars);
						zval garbage;
						ZVAL_COPY_VALUE(&garbage, var);
						ZVAL_COPY_VALUE(var, value);
						zval_ptr_dtor(&garbage);
						return SUCCESS;
					}
					str++;
				} while (str != end);
			}
			if (force) {
				zend_array *symbol_table = zend_rebuild_symbol_table();
				if (symbol_table) {
					zend_hash_update(symbol_table, name, value);
					return SUCCESS;
				}
			}
		} else {
			zend_hash_update_ind(execute_data->symbol_table, name, value);
			return SUCCESS;
		}
	}
	return FAILURE;
}
/* }}} */

ZEND_API zend_result zend_set_local_var_str(const char *name, size_t len, zval *value, bool force) /* {{{ */
{
	zend_execute_data *execute_data = EG(current_execute_data);

	while (execute_data && (!execute_data->func || !ZEND_USER_CODE(execute_data->func->common.type))) {
		execute_data = execute_data->prev_execute_data;
	}

	if (execute_data) {
		if (!(EX_CALL_INFO() & ZEND_CALL_HAS_SYMBOL_TABLE)) {
			zend_ulong h = zend_hash_func(name, len);
			const zend_op_array *op_array = &execute_data->func->op_array;
			if (EXPECTED(op_array->last_var)) {
				zend_string **str = op_array->vars;
				zend_string **end = str + op_array->last_var;

				do {
					if (ZSTR_H(*str) == h &&
					    zend_string_equals_cstr(*str, name, len)) {
						zval *var = EX_VAR_NUM(str - op_array->vars);
						zval garbage;
						ZVAL_COPY_VALUE(&garbage, var);
						ZVAL_COPY_VALUE(var, value);
						zval_ptr_dtor(&garbage);
						return SUCCESS;
					}
					str++;
				} while (str != end);
			}
			if (force) {
				zend_array *symbol_table = zend_rebuild_symbol_table();
				if (symbol_table) {
					zend_hash_str_update(symbol_table, name, len, value);
					return SUCCESS;
				}
			}
		} else {
			zend_hash_str_update_ind(execute_data->symbol_table, name, len, value);
			return SUCCESS;
		}
	}
	return FAILURE;
}
/* }}} */
