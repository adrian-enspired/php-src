--TEST--
Modules: native "::" syntax in new, type hints, extends, and instanceof
--FILE--
<?php
module User {
    public class Profile {
        public function __construct(public string $name) {}
    }
}

$adrian = new User::Profile("adrian");
var_dump($adrian->name);

function relabel(User::Profile $p, string $n): User::Profile {
    return new User::Profile($n);
}
echo relabel($adrian, "mo")->name, "\n";

class LoudProfile extends User::Profile {
    public function shout(): string { return strtoupper($this->name); }
}
$l = new LoudProfile("zed");
echo $l->shout(), "\n";

var_dump($l instanceof User::Profile);
?>
--EXPECT--
string(6) "adrian"
mo
ZED
bool(true)
