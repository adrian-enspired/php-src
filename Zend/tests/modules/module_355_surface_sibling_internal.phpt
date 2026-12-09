--TEST--
PHP Modules: a nested module's public signature may not name a sibling module's internal type
--FILE--
<?php
module M {
    internal module A {
        internal class H {}
    }
    internal module N {
        public class F {
            public function f(): \M\A\H { return new \M\A\H(); }
        }
    }
}
?>
--EXPECTF--
Fatal error: the return type of M\N\F::f() references "M\A\H", which is less visible than M\N\F: "M\A\H" is not a public member of module "M\A" (declare a public supertype instead) in %s on line %d
