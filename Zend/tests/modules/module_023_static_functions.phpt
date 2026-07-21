--TEST--
Modules: module-level static functions are deferred (compile error)
--FILE--
<?php
module Billing {
    public static function tax(int $n): int { return $n; }
}
?>
--EXPECTF--
Fatal error: Module-level static functions are not supported in %s on line %d
