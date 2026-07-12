--TEST--
Modules: internal constants enforce across all fetch routes (fold, VM, constant()); reflection bypasses
--FILE--
<?php
module Billing {
    internal const SECRET = 42;
    public const OPEN = 1;

    public static function reveal(): int { return module::SECRET; }
    public class Reader {
        public function read(): int { return module::SECRET; }
    }
}

echo Billing::reveal(), "\n";
echo (new Billing::Reader())->read(), "\n";
echo Billing::OPEN, "\n";

echo "static: ";
try { echo Billing::SECRET; } catch (\Error $e) { echo $e->getMessage(), "\n"; }

echo "dynamic: ";
try { echo constant("Billing::SECRET"); } catch (\Error $e) { echo $e->getMessage(), "\n"; }

echo "reflection: ", (new ReflectionClassConstant("Billing", "SECRET"))->getValue(), "\n";
?>
--EXPECT--
42
42
1
static: Cannot access internal module constant Billing::SECRET from outside its module
dynamic: Cannot access internal module constant Billing::SECRET from outside its module
reflection: 42
