--TEST--
Modules: chained "Module::Class::member" (static method / constant / property)
--FILE--
<?php
module App {
    public class Service {
        public const TAG = "svc";
        public static int $count = 0;
        public static function make(): string { return "made"; }
    }
    public class Registry {
        public static function tag(): string { return Service::TAG; }
    }
}

echo App::Service::make(), "\n";
echo App::Service::TAG, "\n";
echo App::Service::$count, "\n";
App::Service::$count = 5;
echo App::Service::$count, "\n";

echo App::Registry::tag(), "\n";
?>
--EXPECT--
made
svc
0
5
svc
