--TEST--
Modules: an internal method is sealed to outside subclasses (cannot be overridden)
--FILE--
<?php
module M {
    public class Base {
        internal function f(): string { return "internal-f"; }
        public function callF(): string { return $this->f(); }
    }
}

namespace {
    class Sub extends M\Base {
        public function f(): string { return "HIJACK"; }
    }
}
--EXPECTF--
Fatal error: Cannot override internal method M\Base::f() from outside its module in %s on line %d
