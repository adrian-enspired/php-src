--TEST--
Modules: module-qualified "::" references coexist with static-property class references
--FILE--
<?php
module App {
    public class Service {
        public function __construct(public string $tag = "svc") {}
    }
}

class Registry {
    public static $cls = 'App::Service';
}

$a = new App::Service("a");
echo $a->tag, " ", $a::class, "\n";

$b = new Registry::$cls;
echo $b->tag, " ", $b::class, "\n";

var_dump($a instanceof App::Service);

var_dump($b instanceof Registry::$cls);
?>
--EXPECT--
a App::Service
svc App::Service
bool(true)
bool(true)
