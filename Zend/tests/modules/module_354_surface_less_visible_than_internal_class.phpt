--TEST--
PHP Modules: an internal class's public method may not return a type internal to a module nested in its own
--FILE--
<?php
module M {
    internal class C {
        public function f(): N\H { return new N\H(); }
    }
    internal module N {
        internal class H {}
    }
}
?>
--EXPECTF--
Fatal error: The return type of M\C::f() references "M\N\H", which is less visible than M\C: "M\N\H" is not a public member of module "M\N" (declare a public supertype instead) in %s on line %d
