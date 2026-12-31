--TEST--
Modules: nested modules (flat boundary model) — "Outer\Inner" naming, members, reflection
--FILE--
<?php
module Outer {
    public const OV = "outer";
    public class Widget {}

    public module Inner {
        public const IV = "inner";
        public class Gadget {
            public function who(): string { return "gadget"; }
            public static function tag(): string { return "g"; }
        }
    }
}

namespace {
    echo Outer\OV, "\n";
    var_dump(new Outer\Widget instanceof Outer\Widget);

    var_dump((new ReflectionModule("Outer\Inner"))->getName() === "Outer\Inner");

    echo Outer\Inner\IV, "\n";

    echo Outer\Inner\Gadget::tag(), "\n";
    echo (new Outer\Inner\Gadget)->who(), "\n";

    $r = new ReflectionModule("Outer\Inner");
    echo $r->getName(), " :: ", implode(",", $r->getClassNames()), "\n";
}
--EXPECT--
outer
bool(true)
bool(true)
inner
g
gadget
Outer\Inner :: Outer\Inner\Gadget
