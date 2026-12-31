--TEST--
Modules: an `internal` nested module is visible within its parent but hidden outside it
--FILE--
<?php
module Outer {
    internal class OuterSecret { public function s(): string { return "outer-secret"; } }

    internal module Inner {
        public const IV = "iv";
        public class Gadget { public function who(): string { return "gadget"; } }
        internal class Hidden { public function h(): string { return "hidden"; } }

        public class Api {
            public static function make(): string { return "made"; }

            public static function reachHidden(): string { return (new module::Hidden)->h(); }

            public static function reachUp(): string {
                try { return (new \Outer\OuterSecret)->s(); }
                catch (\Error $e) { return "DENIED: " . $e->getMessage(); }
            }
        }
    }

    public class Sibling {
        public function reach(): string {
            return Inner\IV . "/" . module::Inner\Api::make()
                 . "/" . (new module::Inner\Gadget)->who();
        }
    }

    public class Main {
        public static function fromOuter(): string {
            return (new module::Sibling)->reach() . "/" . module::Inner\Api::reachHidden();
        }
        public static function reachUpProbe(): string {
            return module::Inner\Api::reachUp();
        }
    }
}

namespace {
    echo "inside: ", Outer\Main::fromOuter(), "\n";

    echo "reachUp: ", Outer\Main::reachUpProbe(), "\n";

    $probes = [
        'const'      => fn() => Outer\Inner\IV,
        'static-fn'  => fn() => Outer\Inner\Api::make(),
        'new-member' => fn() => new Outer\Inner\Gadget(),
        'static-on'  => fn() => Outer\Inner\Gadget::who(),
    ];
    foreach ($probes as $label => $probe) {
        try { $probe(); echo "$label: LEAKED\n"; }
        catch (\Error $e) { echo "$label: ", $e->getMessage(), "\n"; }
    }

    try { new Outer\Inner\Hidden(); echo "hidden: LEAKED\n"; }
    catch (\Error $e) { echo "hidden: ", $e->getMessage(), "\n"; }

    $r = new ReflectionModule("Outer\Inner");
    echo "reflect: ", $r->getName(), "\n";
}
--EXPECT--
inside: iv/made/gadget/hidden
reachUp: outer-secret
const: Cannot access Outer\Inner\IV: module "Outer\Inner" is internal to its parent module
static-fn: Cannot access "Outer\Inner\Api": module "Outer\Inner" is internal to its parent module
new-member: Cannot access "Outer\Inner\Gadget": module "Outer\Inner" is internal to its parent module
static-on: Cannot access "Outer\Inner\Gadget": module "Outer\Inner" is internal to its parent module
hidden: Cannot access "Outer\Inner\Hidden": module "Outer\Inner" is internal to its parent module
reflect: Outer\Inner
