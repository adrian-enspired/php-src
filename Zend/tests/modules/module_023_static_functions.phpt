--TEST--
Modules: module static functions on the backing class (M::f() / module::f(), internal)
--FILE--
<?php
module Billing {
    public const RATE = 15;

    public static function tax(int $n): int {
        return $n * module::RATE / 100;
    }
    public static function label(int $n): string {
        return "vat:" . module::tax($n);
    }

    internal static function secret(): string { return "hidden"; }

    public class Helper {
        public function reach(): string {
            return module::secret();
        }
    }
}

echo Billing::tax(200), "\n";
echo Billing::label(100), "\n";
echo (new Billing::Helper())->reach(), "\n";

echo "outside internal: ";
try {
    Billing::secret();
} catch (\Error $e) {
    echo $e->getMessage(), "\n";
}
?>
--EXPECT--
30
vat:15
hidden
outside internal: Cannot call internal method Billing::secret() from outside its module
