--TEST--
Structured exception: a backing type on other classes stays a syntax error
--FILE--
<?php
class X: int extends Exception {}
?>
--EXPECTF--
Parse error: syntax error, unexpected token ":", expecting "{" in %s on line 2
