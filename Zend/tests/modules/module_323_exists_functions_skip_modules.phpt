--TEST--
Modules: class_exists() and friends report a module as no class-like, on every call path
--DESCRIPTION--
Direct calls compile to the frameless variant; dynamic calls use the regular function; a name
whose class entry is already cached takes a fast path. All must agree. Member classes are classes.
--FILE--
<?php
module W { public class C {} public module In {} }

namespace {
    $f = 'class_exists';
    var_dump(
        class_exists('W'),
        class_exists('W', false),
        $f('W'),
        class_exists('W'),
        class_exists('W\In'),
        interface_exists('W'), trait_exists('W'), enum_exists('W'),
        class_exists('W\C'),
        in_array('W', get_declared_classes()),
    );
    new ReflectionModule('W');
    echo "ok\n";
}
--EXPECT--
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(true)
bool(false)
ok
