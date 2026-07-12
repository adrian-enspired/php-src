--TEST--
Modules: native "::" syntax in new, type hints, extends, and instanceof
--FILE--
<?php
module Vendor\User {
    public class Profile {
        public function __construct(public string $name) {}
    }
}

$adrian = new Vendor\User::Profile("adrian");
var_dump($adrian->name);

function relabel(Vendor\User::Profile $p, string $n): Vendor\User::Profile {
    return new Vendor\User::Profile($n);
}
echo relabel($adrian, "mo")->name, "\n";

class LoudProfile extends Vendor\User::Profile {
    public function shout(): string { return strtoupper($this->name); }
}
$l = new LoudProfile("zed");
echo $l->shout(), "\n";

var_dump($l instanceof Vendor\User::Profile);
?>
--EXPECT--
string(6) "adrian"
mo
ZED
bool(true)
