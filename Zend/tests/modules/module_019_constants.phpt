--TEST--
Modules: module-level constants live on a non-instantiable backing class (M\C / module::C)
--FILE--
<?php
module Billing {
    public const RATE = 15;
    public const LABEL = "vat";
    public const DERIVED = module::RATE * 2;

    public class Calc {
        public function tax(int $n): int { return $n * module::RATE / 100; }
        public function label(): string { return module::LABEL; }
    }

    public const Invoice = 99;
    public class Invoice {}
}

namespace {
    echo Billing\RATE, " ", Billing\LABEL, " ", Billing\DERIVED, "\n";
    $c = new Billing\Calc();
    echo $c->tax(200), " ", $c->label(), "\n";
    echo Billing\Invoice, " ";
    var_dump(new Billing\Invoice instanceof Billing\Invoice);
    echo Billing::class, "\n";

    try {
        new Billing();
        echo "INSTANTIATED\n";
    } catch (\Error $e) {
        echo "not instantiable\n";
    }
}
--EXPECT--
15 vat 30
30 vat
99 bool(true)
Billing
not instantiable
