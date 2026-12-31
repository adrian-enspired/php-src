--TEST--
Modules: public members are visible everywhere; internal members only inside the module
--FILE--
<?php
module Billing {
    public class Invoice {
        public function makeLedger(): object {
            return new \Billing\Ledger();
        }
    }
    internal class Ledger {
        public function tag(): string { return "ledger"; }
    }
}

namespace {
    $inv = new Billing\Invoice();
    echo $inv::class, "\n";

    echo $inv->makeLedger()->tag(), "\n";
    echo $inv->makeLedger()::class, "\n";
}
--EXPECT--
Billing\Invoice
ledger
Billing\Ledger
