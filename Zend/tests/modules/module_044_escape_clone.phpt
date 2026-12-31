--TEST--
Modules: internal __clone() gates cloning of an escaped internal object (like private __clone)
--FILE--
<?php
module M {
    internal class Widget {
        public int $n = 1;
        internal function __clone() {}
    }
    public class Freely {
        public int $n = 2;
    }
    public class Api {
        public static function make(): object { return new module::Widget; }
        public static function makeFreely(): Freely { return new module::Freely; }
        public static function cloneInside(Widget $w): object { return clone $w; }
    }
}

namespace {
    $w = M\Api::make();
    $f = M\Api::makeFreely();

    try { $c = clone $w; echo "opcode: cloned\n"; }
    catch (\Error $e) { echo "opcode: ", $e->getMessage(), "\n"; }

    try { $c = clone($w); echo "fn: cloned\n"; }
    catch (\Error $e) { echo "fn: ", $e->getMessage(), "\n"; }

    $ci = M\Api::cloneInside($w);
    echo "inside: cloned n=", $ci->n, "\n";

    $fc = clone $f;
    echo "freely: cloned n=", $fc->n, "\n";
}
--EXPECT--
opcode: Cannot call internal method M\Widget::__clone() from outside its module
fn: Cannot call internal method M\Widget::__clone() from outside its module
inside: cloned n=1
freely: cloned n=2
