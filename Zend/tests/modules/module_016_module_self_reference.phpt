--TEST--
Modules: "module::Member" self-reference in new / type / extends / instanceof
--FILE--
<?php
module Billing {
    public class Ledger {
        public function tag(): string { return "L"; }
    }

    public class Invoice {
        public function make(): module::Ledger {
            return new module::Ledger();
        }
        public function isLedger(object $o): bool {
            return $o instanceof module::Ledger;
        }
    }

    public class BigLedger extends module::Ledger {}

    internal class Secret {
        public function ping(): string { return "secret"; }
    }
    public class Gateway {
        public function reach(): string {
            return (new module::Secret())->ping();
        }
    }
}

namespace {
    $inv = new Billing\Invoice();
    $l = $inv->make();
    echo get_class($l), " ", $l->tag(), "\n";
    var_dump($inv->isLedger($l));
    var_dump($inv->isLedger(new stdClass()));
    var_dump(new Billing\BigLedger() instanceof Billing\Ledger);
    echo (new Billing\Gateway())->reach(), "\n";
}
--EXPECT--
Billing\Ledger L
bool(true)
bool(false)
bool(true)
secret
