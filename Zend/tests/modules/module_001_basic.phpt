--TEST--
Modules: a module block declares classes named in the module's namespace
--FILE--
<?php
module Vendor\User {
    public class Profile {
        public function __construct(public string $name) {}
    }
    public class GuestUser {}
}

namespace Vendor {
    var_dump(class_exists('Vendor\User\Profile'));
    var_dump(class_exists('Vendor\User\GuestUser'));

    $c = 'Vendor\User\Profile';
    $o = new $c('adrian');
    var_dump($o->name);
    echo $o::class, "\n";
    echo get_class($o), "\n";
}
--EXPECT--
bool(true)
bool(true)
string(6) "adrian"
Vendor\User\Profile
Vendor\User\Profile
