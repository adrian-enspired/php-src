--TEST--
Modules: "Module::Member::class" yields the member's canonical name (like get_class / $obj::class)
--FILE--
<?php
module M {
    public class C {}
    internal class Sec {}
    public module Inner { public class D {} }
}

var_dump(M::C::class);
var_dump(\M::C::class);
var_dump(M::Inner::D::class);

var_dump(M::Sec::class);

$o = new M::C;
var_dump($o::class === M::C::class);
var_dump(get_class($o) === M::C::class);
?>
--EXPECT--
string(4) "M::C"
string(4) "M::C"
string(11) "M::Inner::D"
string(6) "M::Sec"
bool(true)
bool(true)
