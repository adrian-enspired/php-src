--TEST--
Modules: Reflection treats an `internal` constructor as nonpublic, like a private one
--FILE--
<?php
module Billing {
    public class TaxReport {
        internal function __construct(public array $data) {}
    }
}

namespace {
    echo "new: ";
    try { new Billing\TaxReport(['a' => 1]); echo "LEAKED\n"; }
    catch (\Error $e) { echo $e->getMessage(), "\n"; }

    echo "ReflectionClass::newInstanceArgs: ";
    try { (new ReflectionClass('Billing\TaxReport'))->newInstanceArgs([['a' => 1]]); echo "LEAKED\n"; }
    catch (ReflectionException $e) { echo $e->getMessage(), "\n"; }

    echo "isInstantiable: ", var_export((new ReflectionClass('Billing\TaxReport'))->isInstantiable(), true), "\n";

    $class = new ReflectionClass('Billing\TaxReport');
    $report = $class->newInstanceWithoutConstructor();
    $class->getConstructor()->invoke($report, ['a' => 1]);
    echo "without constructor + invoke: ", json_encode($report->data), "\n";
}
--EXPECT--
new: Call to internal Billing\TaxReport::__construct() from global scope
ReflectionClass::newInstanceArgs: Access to non-public constructor of class Billing\TaxReport
isInstantiable: false
without constructor + invoke: {"a":1}
