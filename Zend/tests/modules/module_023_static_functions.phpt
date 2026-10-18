--TEST--
Modules: a module has no static functions (syntax error)
--FILE--
<?php
// A module declares functions, not methods: `static function` in a module block is a
// syntax error. Class-level static methods on member classes are unaffected.
module Billing {
    public static function tax(int $n): int { return $n; }
}
?>
--EXPECTF--
Parse error: syntax error, unexpected token "static" in %s on line %d
