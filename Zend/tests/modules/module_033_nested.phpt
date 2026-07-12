--TEST--
Modules: nested modules (flat boundary model) — "Outer::Inner" naming, members, reflection
--FILE--
<?php
module Outer {
    public const OV = "outer";
    public class Widget {}

    public module Inner {
        public const IV = "inner";
        public static function make(): string { return "inner-make"; }
        public class Gadget {
            public function who(): string { return "gadget"; }
            public static function tag(): string { return "g"; }
        }
    }
}

echo Outer::OV, "\n";
var_dump(new Outer::Widget instanceof Outer::Widget);

var_dump(class_exists("Outer::Inner"));

echo Outer::Inner::IV, "\n";
echo Outer::Inner::make(), "\n";

echo Outer::Inner::Gadget::tag(), "\n";
$c = "Outer::Inner::Gadget";
echo (new $c)->who(), "\n";

$r = new ReflectionModule("Outer::Inner");
echo $r->getName(), " :: ", implode(",", $r->getClasses()), "\n";
?>
--EXPECT--
outer
bool(true)
bool(true)
inner
inner-make
g
gadget
Outer::Inner :: Outer::Inner::Gadget
