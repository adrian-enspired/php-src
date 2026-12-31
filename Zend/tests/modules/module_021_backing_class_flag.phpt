--TEST--
Modules: the backing class is a module (not "abstract") — instantiation message
--FILE--
<?php
module Payments {
    public const MODE = "live";
    public class Gateway {}
}

namespace {
    try {
        new Payments();
    } catch (\Error $e) {
        echo $e->getMessage(), "\n";
    }

    echo Payments\MODE, " ", (new Payments\Gateway() instanceof Payments\Gateway ? "ok" : "no"), "\n";
}
--EXPECT--
Cannot instantiate module Payments
live ok
