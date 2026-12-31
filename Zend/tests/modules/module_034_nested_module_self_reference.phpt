--TEST--
Modules: "module::" self-references from a member class of a nested module; internal gated from outside
--FILE--
<?php
module Outer {
    public module Inner {
        public class Gadget {
            public function who(): string { return "gadget"; }
            public static function make(): string { return "made"; }
        }
        internal class Secret { public function s(): string { return "secret"; } }

        public class Api {
            public static function build(): string {
                return (new module::Gadget)->who()
                     . "/" . module::Gadget::make()
                     . "/" . (new module::Secret)->s();
            }
        }
    }
}

namespace {
    echo Outer\Inner\Api::build(), "\n";

    try {
        new Outer\Inner\Secret();
        echo "LEAKED\n";
    } catch (\Error $e) {
        echo $e->getMessage(), "\n";
    }
}
--EXPECT--
gadget/made/secret
Cannot access internal module member "Outer\Inner\Secret" from outside its module
