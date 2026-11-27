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

// Outer members unchanged
echo Outer\OV, "\n";
var_dump(new Outer\Widget instanceof Outer\Widget);

// The nested module is named "Outer\Inner".
var_dump((new ReflectionModule("Outer\Inner"))->getName() === "Outer\Inner");

// Nested module-level members
echo Outer\Inner\IV, "\n";

// Nested member class: static access and instantiation.
echo Outer\Inner\Gadget::tag(), "\n";
echo (new Outer\Inner\Gadget)->who(), "\n";

// Reflection sees the nested module and its members
$r = new ReflectionModule("Outer\Inner");
echo $r->getName(), " :: ", implode(",", $r->getClassNames()), "\n";
?>
--EXPECT--
outer
bool(true)
bool(true)
inner
g
gadget
Outer\Inner :: Outer\Inner\Gadget
