--TEST--
Modules: a module definition block takes the module's full name
--DESCRIPTION--
`module X\Y\Z {}` defines module X\Y\Z; no namespace statement is involved.
--FILE--
<?php
module X\Y\Z {
    public class C {}
}
namespace {
    var_dump(new X\Y\Z\C);
}
?>
--EXPECT--
object(X\Y\Z\C)#1 (0) {
}
