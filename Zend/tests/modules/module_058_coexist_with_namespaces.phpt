--TEST--
Modules: module blocks coexist with namespace blocks in a module file
--DESCRIPTION--
A module file holds module blocks and namespace {} blocks; code outside both is an error.
--FILE--
<?php
namespace A { class D {} }
module Xy { public class C {} }
namespace B { }
namespace {
    var_dump(new A\D, new Xy\C);
}
?>
--EXPECT--
object(A\D)#1 (0) {
}
object(Xy\C)#2 (0) {
}
