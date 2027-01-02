--TEST--
Modules: a module definition names the module in full; its members are named in that namespace
--DESCRIPTION--
`module X\Y\Z { … }` declares the module X\Y\Z, and its block is the namespace X\Y\Z: a member C
is X\Y\Z\C, not X\Y\C. Code outside the module goes in a namespace block.
--FILE--
<?php
module X\Y\Z {
    public class C {}
    public const V = 42;
}

namespace X\Y {
    var_dump(class_exists('X\Y\Z\C'));
    var_dump(class_exists('X\Y\C'));
    var_dump(class_exists('X\Y\X\Y\Z\C'));

    $o = new \X\Y\Z\C;
    echo $o::class, "\n";
    echo \X\Y\Z\V, "\n";
}
--EXPECT--
bool(true)
bool(false)
bool(false)
X\Y\Z\C
42
