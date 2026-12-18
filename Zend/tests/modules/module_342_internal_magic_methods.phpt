--TEST--
Modules: an internal magic method behaves as a private one does
--FILE--
<?php
// Methods the engine calls implicitly warn, as for private, and still run from anywhere.
module M {
    class C {
        internal function __get($n) { return "get"; }
        internal function __invoke() { return 'inv'; }
        internal function __serialize(): array { return ['s' => 1]; }
        internal function __clone() {}
        internal function __destruct() { echo "[destructed]\n"; }
        internal function __construct() {}
    }
    function make() { return new C; }
    function drop($c) { $c = null; }
}
$c = M\make();
foreach ([
    'get' => fn() => $c->zz,
    'invoke' => fn() => $c(),
    'serialize' => fn() => serialize($c),
    'clone' => fn() => clone $c,
    'new' => fn() => new M\C,
] as $k => $f) {
    try { $r = var_export($f(), true); echo "$k: $r\n"; }
    catch (Error $e) { echo "$k: ", $e->getMessage(), "\n"; }
}
try { unset($c); } catch (Error $e) { echo "destruct: ", $e->getMessage(), "\n"; }
// __toString, like a private one, cannot implement Stringable
eval('module N { class S { internal function __toString(): string { return ""; } } }');
class_exists('N\S');   // an inline member is declared, and linked, on its first lookup
?>
--EXPECTF--
Warning: The magic method M\C::__get() must have public visibility in %s on line %d

Warning: The magic method M\C::__invoke() must have public visibility in %s on line %d

Warning: The magic method M\C::__serialize() must have public visibility in %s on line %d
get: 'get'
invoke: 'inv'
serialize: 'O:3:"M\\C":1:{s:1:"s";i:1;}'
clone: Cannot call internal method M\C::__clone() from outside its module
new: Call to internal M\C::__construct() from global scope
destruct: Call to internal M\C::__destruct() from global scope

Warning: The magic method N\S::__toString() must have public visibility in %s on line %d

Fatal error: Access level to N\S::__toString() must be public (as in class Stringable) in %s on line %d
