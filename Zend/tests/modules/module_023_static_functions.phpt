--TEST--
Modules: module-level static functions are deferred (compile error)
--FILE--
<?php
module Billing {
    public static function tax(int $n): int { return $n; }
}
?>
--EXPECTF--
Fatal error: Module-level static functions are not supported (deferred to a future proposal); a module may declare classes, interfaces, enums, traits, constants, and nested modules in %s on line %d
