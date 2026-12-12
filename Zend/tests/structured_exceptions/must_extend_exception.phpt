--TEST--
Structured exception: must extend Exception
--FILE--
<?php
final class X extends Error implements StructuredException {}
?>
--EXPECTF--
Fatal error: Class X cannot implement interface StructuredException, extend Exception instead in %s on line %d
