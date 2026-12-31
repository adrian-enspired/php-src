--TEST--
Module functions: nested modules — composition, and outermost-first gating for functions
--FILE--
<?php
module App\Core {
    public function ping(): string { return "core"; }
    public module Open {
        public function g(): string { return "open-g"; }
        internal function guts(): string { return "guts"; }
    }
    internal module Secret {
        public function w(): string { return "w"; }
    }
    public class Bridge {
        public function callSecret(): string { return \App\Core\Secret\w(); }
    }
}

namespace App {
    echo \App\Core\ping(), "\n";
    echo \App\Core\Open\g(), "\n";

    try { \App\Core\Open\guts(); echo "LEAK\n"; } catch (\Error $e) { echo "gated-inner\n"; }

    try { \App\Core\Secret\w(); echo "LEAK\n"; } catch (\Error $e) { echo "gated-outer\n"; }

    echo (new \App\Core\Bridge())->callSecret(), "\n";
}
--EXPECT--
core
open-g
gated-inner
gated-outer
w
