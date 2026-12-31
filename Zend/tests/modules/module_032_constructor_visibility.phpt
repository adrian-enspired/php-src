--TEST--
Modules: a public class with an internal constructor is instantiable only inside the module
--FILE--
<?php
module Billing {
    public class TaxReport {
        internal function __construct(public array $data) {}
        public function total(): int { return array_sum($this->data); }
    }
    public class Api {
        public static function report(array $d): TaxReport {
            return new module::TaxReport($d);
        }
    }
    public class Config {
        public function __construct(public string $env = "prod") {}
    }
}

namespace {
    echo Billing\Api::report([10, 20, 30])->total(), "\n";

    echo (new Billing\Config("dev"))->env, "\n";

    echo "outside: ";
    try {
        new Billing\TaxReport([1, 2]);
        echo "LEAKED\n";
    } catch (\Error $e) {
        echo $e->getMessage(), "\n";
    }
}
--EXPECT--
60
dev
outside: Call to internal Billing\TaxReport::__construct() from global scope
