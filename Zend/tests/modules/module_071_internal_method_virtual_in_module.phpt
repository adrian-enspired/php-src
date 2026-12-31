--TEST--
Modules: internal methods stay virtual WITHIN the module and the seal does not over-restrict
--FILE--
<?php
module M {
    public class Base {
        internal function f(): string { return "base-f"; }
        public function callF(): string { return $this->f(); }
    }
    public class Derived extends Base {
        internal function f(): string { return "derived-f"; }
    }
    public class Pub {
        public function g(): string { return "pub-g"; }
    }
}

namespace {
    echo (new M\Derived)->callF(), "\n";

    class Outside extends M\Base {}
    echo (new Outside)->callF(), "\n";

    class PubSub extends M\Pub { public function g(): string { return "overridden"; } }
    echo (new PubSub)->g(), "\n";

    class Caller extends M\Base {
        public function reach(): string { try { return parent::f(); } catch (\Error $e) { return "denied"; } }
    }
    echo (new Caller)->reach(), "\n";
}
--EXPECT--
derived-f
base-f
overridden
denied
