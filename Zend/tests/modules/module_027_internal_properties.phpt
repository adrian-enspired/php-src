--TEST--
Modules: internal properties enforce (static on a member class, instance on member classes)
--FILE--
<?php
module Bank {
    public class Ledger {
        internal static int $balance = 0;
        public static function credit(int $n): void { self::$balance += $n; }
        public static function balance(): int { return self::$balance; }
    }

    public class Account {
        internal string $pin = "0000";
        public function check(string $p): bool { return $this->pin === $p; }
        public function rotate(string $p): void { $this->pin = $p; }
    }
}

namespace {
    Bank\Ledger::credit(50);
    Bank\Ledger::credit(25);
    echo Bank\Ledger::balance(), "\n";
    echo "outside static: ";
    try { echo Bank\Ledger::$balance; } catch (\Error $e) { echo $e->getMessage(), "\n"; }

    $a = new Bank\Account();
    $a->rotate("1234");
    var_dump($a->check("1234"));
    echo "outside instance read: ";
    try { echo $a->pin; } catch (\Error $e) { echo $e->getMessage(), "\n"; }
    echo "outside instance write: ";
    try { $a->pin = "9999"; echo "ALLOWED\n"; } catch (\Error $e) { echo "blocked: ", $e->getMessage(), "\n"; }
}
--EXPECT--
75
outside static: Cannot access internal module property Bank\Ledger::$balance from outside its module
bool(true)
outside instance read: Cannot access internal module property Bank\Account::$pin from outside its module
outside instance write: blocked: Cannot access internal module property Bank\Account::$pin from outside its module
