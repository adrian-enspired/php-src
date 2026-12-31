--TEST--
Modules: a module has no static functions (syntax error)
--FILE--
<?php
module Billing {
    public static function tax(int $n): int { return $n; }
}
?>
--EXPECTF--
Parse error: syntax error, unexpected token "static" in %s on line %d
