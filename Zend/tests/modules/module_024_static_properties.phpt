--TEST--
Modules: module-level static properties are deferred (compile error)
--FILE--
<?php
module Counter {
    public static int $count = 0;
}
?>
--EXPECTF--
Fatal error: Module-level static properties are not supported (deferred to a future proposal); a module may declare classes, interfaces, enums, traits, constants, and nested modules in %s on line %d
