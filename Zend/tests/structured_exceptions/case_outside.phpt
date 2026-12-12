--TEST--
Structured exception: case outside enums and structured exceptions
--FILE--
<?php
class X extends Exception {
    case A;
}
?>
--EXPECTF--
Fatal error: Case can only be used in enums and structured exceptions in %s on line 3
