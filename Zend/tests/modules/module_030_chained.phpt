--TEST--
Modules: chained "Module::Class::member" (static method / constant / property)
--FILE--
<?php
module Vendor\App {
    public class Service {
        public const TAG = "svc";
        public static int $count = 0;
        public static function make(): string { return "made"; }
    }
    public class Registry {
        public static function tag(): string { return Service::TAG; }
    }
}

echo Vendor\App::Service::make(), "\n";
echo Vendor\App::Service::TAG, "\n";
echo Vendor\App::Service::$count, "\n";
Vendor\App::Service::$count = 5;
echo Vendor\App::Service::$count, "\n";

echo Vendor\App::Registry::tag(), "\n";
?>
--EXPECT--
made
svc
0
5
svc
