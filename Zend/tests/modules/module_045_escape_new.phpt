--TEST--
Modules: an internal class cannot be re-instantiated from outside via an escaped instance
--FILE--
<?php
module M {
    internal class Widget {
        public function pub(): string { return "pub"; }
    }
    public class Api {
        public static function make(): object { return new module::Widget; }
        public static function reNew(Widget $w): object { return new $w; }
    }
}

namespace {
    $w = M\Api::make();

    echo "surface: ", $w->pub(), "\n";

    try { $x = new $w; echo "new \$w: made\n"; }
    catch (\Error $e) { echo "new \$w: ", $e->getMessage(), "\n"; }

    try { $x = new ($w::class); echo "new ::class: made\n"; }
    catch (\Error $e) { echo "new ::class: ", $e->getMessage(), "\n"; }

    $cn = get_class($w);
    try { $x = new $cn; echo "new get_class: made\n"; }
    catch (\Error $e) { echo "new get_class: ", $e->getMessage(), "\n"; }

    echo "inside: ", get_class(M\Api::reNew($w)), "\n";
}
--EXPECT--
surface: pub
new $w: Cannot instantiate internal module member "M\Widget" from outside its module
new ::class: Cannot access internal module member "M\Widget" from outside its module
new get_class: Cannot access internal module member "M\Widget" from outside its module
inside: M\Widget
