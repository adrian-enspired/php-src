--TEST--
Module functions: inline `function` in the module block — default public, module-only (no projection)
--FILE--
<?php
module Billing {
    public function tax(int $n): int { return rate() + $n; }
    internal function rate(): int { return 10; }
    public class Svc {
        public function viaModule(): int { return module::rate(); }
        public function viaBare(): int { return rate(); }
    }
}

var_dump(Billing::tax(5));
var_dump(Billing::tax(5));

try { Billing::rate(); echo "LEAK\n"; } catch (\Error $e) { echo $e->getMessage(), "\n"; }
$s = new Billing::Svc();
var_dump($s->viaModule());
var_dump($s->viaBare());

var_dump(function_exists('Billing\tax'));

module Fallback {
    public function len(): int { return strlen("abcd"); }
}
var_dump(Fallback::len());
?>
--EXPECT--
int(15)
int(15)
Cannot call internal module function Billing::rate() from outside its module
int(10)
int(10)
bool(false)
int(4)
