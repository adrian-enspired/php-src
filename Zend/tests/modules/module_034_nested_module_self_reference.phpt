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

        // "module::" self-references from inside a member class of the nested module.
        public class Api {
            public static function build(): string {
                return (new module::Gadget)->who()          // module::Gadget
                     . "/" . module::Gadget::make()          // module::Gadget::make()
                     . "/" . (new module::Secret)->s();      // internal, allowed inside
            }
        }
    }
}

echo Outer\Inner\Api::build(), "\n";

// internal member is gated when named from outside
try {
    new Outer\Inner\Secret();
    echo "LEAKED\n";
} catch (\Error $e) {
    echo $e->getMessage(), "\n";
}
?>
--EXPECT--
gadget/made/secret
Cannot access internal module member "Outer\Inner\Secret" from outside its module
