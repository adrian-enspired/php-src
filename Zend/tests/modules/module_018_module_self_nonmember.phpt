--TEST--
Modules: "module::X" requires X to be a declared member of the current module
--FILE--
<?php
module M {
    public class A {}
    public class B {
        public function f(): module::Nope {}
    }
}
?>
--EXPECTF--
Fatal error: "M::Nope" is not a member of module "M" in %s on line %d
