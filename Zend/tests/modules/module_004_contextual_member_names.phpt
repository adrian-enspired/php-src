--TEST--
Modules: "module" and "internal" are contextual keywords, usable as member names
--DESCRIPTION--
"internal" is a module visibility modifier and "module" declares modules, but both are
contextual keywords: they may still be used as method, constant or property names, and ordinary
member-name uses keep compiling while both still work in their keyword roles.
--FILE--
<?php
namespace {
    class Registry {
        const module = 'const module';
        const internal = 'const internal';
        public function module(): string { return 'method module'; }
        public function internal(): string { return 'method internal'; }
        public $internal = 'prop internal';
    }
    $r = new Registry();
    echo $r->module(), " / ", $r->internal(), "\n";
    echo Registry::module, " / ", Registry::internal, "\n";
    echo $r->internal, "\n";
}

module M {
    internal class Hidden {}
    public class Shown {}
}

namespace {
    echo (new M\Shown()) instanceof M\Shown ? "Shown ok\n" : "FAIL\n";
    try { new M\Hidden(); echo "LEAK\n"; }
    catch (\Error $e) { echo "Hidden gated: ", $e->getMessage(), "\n"; }
}
--EXPECT--
method module / method internal
const module / const internal
prop internal
Shown ok
Hidden gated: Cannot access internal module member "M\Hidden" from outside its module
