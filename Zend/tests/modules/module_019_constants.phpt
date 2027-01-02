--TEST--
Modules: inline module constants (M\C, module::C); a constant and a class may share a name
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
}
--EXPECT--
15 vat 30
30 vat
99 bool(true)
