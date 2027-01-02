--TEST--
Modules: dynamic "instanceof $name" sees through an internal type (identity), like literal instanceof / is_a
--FILE--
<?php
module M {
    internal class Sec {}
    public class Api { public static function make(): object { return new module::Sec; } }
}

namespace {
    $o = M\Api::make();
    $n = "M\Sec";

    var_dump($o instanceof M\Sec);
    var_dump($o instanceof $n);
    var_dump(is_a($o, "M\Sec"));
    var_dump(is_a($o, $n));
    var_dump((new stdClass) instanceof $n);

    try { $x = new $n; echo "LEAK\n"; } catch (\Error $e) { echo "new denied: ", $e->getMessage(), "\n"; }
}
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(false)
new denied: Cannot access internal module member "M\Sec" from outside its module
