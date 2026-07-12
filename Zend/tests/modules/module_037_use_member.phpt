--TEST--
Modules: "use Module::Member" imports a module member (default/explicit alias, chained, internal)
--FILE--
<?php
module Billing {
    public class Ledger { public function tag(): string { return "ledger"; } }
    public class Invoice { public function tag(): string { return "invoice"; } }
    internal class Secret { public function s(): string { return "secret"; } }
}
module VendorName\User {
    public class Profile { public function tag(): string { return "profile"; } }
}
module Outer {
    public module Inner {
        public class Gadget { public function who(): string { return "gadget"; } }
    }
}

use Billing::Ledger;
use Billing::Invoice as Inv;
use VendorName\User::Profile;
use Outer::Inner::Gadget;

echo (new Ledger)->tag(), "\n";
echo (new Inv)->tag(), "\n";
echo (new Profile)->tag(), "\n";
echo (new Gadget)->who(), "\n";

function useLedger(Ledger $l): string { return $l instanceof Ledger ? "yes" : "no"; }
echo useLedger(new Ledger), "\n";

use Billing::Secret;
try { new Secret(); echo "LEAKED\n"; }
catch (\Error $e) { echo $e->getMessage(), "\n"; }
?>
--EXPECT--
ledger
invoice
profile
gadget
yes
Cannot access internal module member "Billing::Secret" from outside its module
