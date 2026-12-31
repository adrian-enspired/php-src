--TEST--
Modules: ReflectionModule introspects a declared module
--FILE--
<?php
module Vendor\Shop {
    public class Cart {}
    public class Order {}
    internal class Ledger {}
}

namespace Vendor {
    $r = new \ReflectionModule('Vendor\Shop');
    echo $r->getName(), "\n";
    echo $r->name, "\n";

    $classes = $r->getClassNames();
    sort($classes);
    var_dump($classes);

    echo $r->getSymbolVisibility('Vendor\Shop\Cart'), "\n";
    echo $r->getSymbolVisibility('Vendor\Shop\Ledger'), "\n";

    try {
        new \ReflectionModule('Does\NotExist');
    } catch (\ReflectionException $e) {
        echo $e->getMessage(), "\n";
    }

    try {
        $r->getSymbolVisibility('Vendor\Shop\Nope');
    } catch (\ReflectionException $e) {
        echo $e->getMessage(), "\n";
    }

    // "::" is not a member separator
    var_dump($r->hasMember('Vendor\Shop::Cart'), $r->hasMember('Vendor\Shop\Cart'));
}
--EXPECT--
Vendor\Shop
Vendor\Shop
array(3) {
  [0]=>
  string(16) "Vendor\Shop\Cart"
  [1]=>
  string(18) "Vendor\Shop\Ledger"
  [2]=>
  string(17) "Vendor\Shop\Order"
}
public
internal
Module "Does\NotExist" does not exist
Symbol "Vendor\Shop\Nope" is not a member of module "Vendor\Shop"
bool(false)
bool(true)
