--TEST--
PHP Modules: reflection reports `internal` as a visibility: IS_MODULE_INTERNAL(_SET), isPublic(), isModuleInternalSet()
--FILE--
<?php
module M {
    public class C {
        internal function f() {}
        public function g() {}
        internal static function s() {}
        internal int $p = 1;
        public internal(set) int $q = 1;
        public int $r = 1;
        internal const K = 1;
        final public const P = 1;
    }
}

namespace {
    $refs = [
        new ReflectionMethod('M\C', 'f'), new ReflectionMethod('M\C', 'g'), new ReflectionMethod('M\C', 's'),
        new ReflectionProperty('M\C', 'p'), new ReflectionProperty('M\C', 'q'), new ReflectionProperty('M\C', 'r'),
        new ReflectionClassConstant('M\C', 'K'), new ReflectionClassConstant('M\C', 'P'),
    ];
    foreach ($refs as $r) {
        $mods = $r->getModifiers();
        printf("%s: [%s] public=%d internal=%d internal_set=%d isPublic=%d isModuleInternal=%d%s\n", $r->name,
            implode(' ', Reflection::getModifierNames($mods)),
            (bool) ($mods & ReflectionMethod::IS_PUBLIC),
            (bool) ($mods & ReflectionMethod::IS_MODULE_INTERNAL),
            (bool) ($mods & ReflectionProperty::IS_MODULE_INTERNAL_SET),
            $r->isPublic(), $r->isModuleInternal(),
            $r instanceof ReflectionProperty ? ' isModuleInternalSet=' . (int) $r->isModuleInternalSet() : '');
    }
    var_dump(ReflectionMethod::IS_MODULE_INTERNAL === ReflectionProperty::IS_MODULE_INTERNAL,
        ReflectionProperty::IS_MODULE_INTERNAL === ReflectionClassConstant::IS_MODULE_INTERNAL,
        ReflectionClassConstant::IS_MODULE_INTERNAL === ReflectionModule::IS_MODULE_INTERNAL);
}
--EXPECT--
f: [internal] public=0 internal=1 internal_set=0 isPublic=0 isModuleInternal=1
g: [public] public=1 internal=0 internal_set=0 isPublic=1 isModuleInternal=0
s: [internal static] public=0 internal=1 internal_set=0 isPublic=0 isModuleInternal=1
p: [internal] public=0 internal=1 internal_set=0 isPublic=0 isModuleInternal=1 isModuleInternalSet=0
q: [public internal(set)] public=1 internal=0 internal_set=1 isPublic=1 isModuleInternal=0 isModuleInternalSet=1
r: [public] public=1 internal=0 internal_set=0 isPublic=1 isModuleInternal=0 isModuleInternalSet=0
K: [internal] public=0 internal=1 internal_set=0 isPublic=0 isModuleInternal=1
P: [final public] public=1 internal=0 internal_set=0 isPublic=1 isModuleInternal=0
bool(true)
bool(true)
bool(true)
