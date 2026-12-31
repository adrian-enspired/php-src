--TEST--
Modules: internal enforcement at runtime — dynamic references and autoloaded members
--FILE--
<?php
module Shop {
    public class Cart {
        public function newLine(): object {
            $c = 'Shop\LineItem';
            return new $c();
        }
    }
    internal class LineItem {
        public function label(): string { return "line"; }
    }
}

namespace {
    $cart = new Shop\Cart();
    echo $cart->newLine()->label(), "\n";

    $name = 'Shop\LineItem';
    try {
        new $name();
        echo "NOT BLOCKED\n";
    } catch (\Error $e) {
        echo get_class($e), ": ", $e->getMessage(), "\n";
    }

    $pub = 'Shop\Cart';
    echo (new $pub())::class, "\n";
}
--EXPECT--
line
Error: Cannot access internal module member "Shop\LineItem" from outside its module
Shop\Cart
