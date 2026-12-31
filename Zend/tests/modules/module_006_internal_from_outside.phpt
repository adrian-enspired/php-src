--TEST--
Modules: referencing an internal member from outside is a RUNTIME error (like private/protected)
--FILE--
<?php
module Billing {
    public class Invoice {}
    internal class Ledger {}
}

namespace {
    echo "before\n";
    if (false) {
        new Billing\Ledger();
    }
    function never_called() {
        return new Billing\Ledger();
    }
    echo "after\n";

    try {
        new Billing\Ledger();
        echo "LEAKED\n";
    } catch (\Error $e) {
        echo $e->getMessage(), "\n";
    }

    var_dump(new Billing\Invoice instanceof Billing\Invoice);
}
--EXPECT--
before
after
Cannot access internal module member "Billing\Ledger" from outside its module
bool(true)
