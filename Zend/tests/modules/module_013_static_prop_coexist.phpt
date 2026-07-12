--TEST--
Modules: module-qualified "::" references coexist with static-property class references
--FILE--
<?php
module Vendor\App {
    public class Service {
        public function __construct(public string $tag = "svc") {}
    }
}

class Registry {
    public static $cls = 'Vendor\App::Service';
}

$a = new Vendor\App::Service("a");
echo $a->tag, " ", $a::class, "\n";

$b = new Registry::$cls;
echo $b->tag, " ", $b::class, "\n";

var_dump($a instanceof Vendor\App::Service);

var_dump($b instanceof Registry::$cls);
?>
--EXPECT--
a Vendor\App::Service
svc Vendor\App::Service
bool(true)
bool(true)
