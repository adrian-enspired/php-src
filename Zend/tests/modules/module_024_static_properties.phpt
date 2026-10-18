--TEST--
Modules: a module has no static properties (syntax error)
--FILE--
<?php
module Counter {
    public static int $count = 0;
}
?>
--EXPECTF--
Parse error: syntax error, unexpected token "static" in %s on line %d
