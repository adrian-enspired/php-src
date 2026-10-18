--TEST--
Modules: a module has no static properties (syntax error)
--FILE--
<?php
// `static` property declarations in a module block are a syntax error. Static properties
// on member classes are unaffected.
module Counter {
    public static int $count = 0;
}
?>
--EXPECTF--
Parse error: syntax error, unexpected token "static" in %s on line %d
