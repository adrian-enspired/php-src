--TEST--
Modules: access gating walks boundaries outermost-first and short-circuits
--DESCRIPTION--
To reach A\B\C the accessor crosses each module boundary in order — "does A expose B?" is asked
BEFORE "does B expose C?", and the first denial wins. So a
PUBLIC member of an INTERNAL nested module is unreachable from outside: it is denied at the OUTER
boundary and the public leaf is never consulted. A member of a PUBLIC nested module is gated only
by its own visibility. A nested module never decides its own visibility — its container does.
--FILE--
<?php
module App\Core {
    internal module Secret {
        public class Widget { public function w(): string { return "w"; } }
    }
    public module Open {
        public class Gadget { public function g(): string { return "g"; } }
        internal class Guts {}
    }
}

namespace App {
    echo (new \App\Core\Open\Gadget())->g(), "\n";

    try { new \App\Core\Open\Guts(); echo "LEAK\n"; } catch (\Error $e) { echo "gated-inner: ", $e->getMessage(), "\n"; }

    try { new \App\Core\Secret\Widget(); echo "LEAK\n"; } catch (\Error $e) { echo "gated-outer: ", $e->getMessage(), "\n"; }

    var_dump(class_exists('App\Core\Secret\Widget'));
}
--EXPECT--
g
gated-inner: Cannot access internal module member "App\Core\Open\Guts" from outside its module
gated-outer: Cannot access "App\Core\Secret\Widget": module "App\Core\Secret" is internal to its parent module
bool(true)
