--TEST--
Modules: which implementation runs, and who may call it, after an internal override (in-process)
--DESCRIPTION--
Runtime dispatch after overrides that link successfully. This runs in-process, so it is also
checked under opcache/JIT. private -> internal outside the module is in module_459, because the
engine modes disagree there. Flagged:
- protected -> internal: a global grandchild loses the protected access it had, and in another
  module the parent's own call is denied.
- internal -> internal in a nested module: the parent module may not call the override.
--FILE--
<?php
module M {
    public class P {
        private function priv() { return 'P::priv'; }
        protected function prot() { return 'P::prot'; }
        internal function intl() { return 'P::intl'; }
        public function callPriv() { return $this->priv(); }
        public function callProt() { return $this->prot(); }
        public function callIntl() { return $this->intl(); }
    }
    // same module: protected -> internal (allowed), private -> internal (shadow)
    public class Same extends P {
        internal function prot() { return 'Same::prot'; }
        internal function priv() { return 'Same::priv'; }
    }
    public module N {
        // nested module: internal -> internal override is allowed at link time
        public class Nested extends \M\P {
            internal function intl() { return 'Nested::intl'; }
        }
    }
}
module O {
    public class Other extends \M\P {
        internal function prot() { return 'Other::prot'; }     // protected -> internal
        internal function priv() { return 'Other::priv'; }     // private -> internal
    }
    public class OtherPub extends \M\P {
        public function priv() { return 'OtherPub::priv'; }    // vanilla analog: private -> public
    }
    public function callProt(Other $o) { return $o->prot(); }
}
// global subclass of the same-module class whose protected f() became internal
class G extends M\Same {
    public function useProt() { return $this->prot(); }
}

function t(string $label, callable $f): void {
    try { $r = $f(); } catch (Error $e) { $r = $e->getMessage(); }
    echo $label, ": ", $r, "\n";
}

echo "-- private shadowing (P::callPriv must reach P::priv) --\n";
t('vanilla private->public, other module', fn() => (new O\OtherPub)->callPriv());
t('private->internal, same module', fn() => (new M\Same)->callPriv());
// private->internal in another module: VM and optimizer disagree -- see module_459

echo "-- protected -> internal --\n";
t('same module, P::callProt', fn() => (new M\Same)->callProt());
// flagged: protected f() narrowed to internal: subclass G (global) loses access it had via P
t('same module, global grandchild calls prot()', fn() => (new G)->useProt());
// flagged: protected -> internal in another module links, then P's own call is denied
t('other module, P::callProt', fn() => (new O\Other)->callProt());
t('other module, O code calls prot()', fn() => O\callProt(new O\Other));

echo "-- internal -> internal in a nested module --\n";
t('M code (P::callIntl) on Nested', fn() => (new M\N\Nested)->callIntl());
t('M code (P::callIntl) on P', fn() => (new M\P)->callIntl());
?>
--EXPECT--
-- private shadowing (P::callPriv must reach P::priv) --
vanilla private->public, other module: P::priv
private->internal, same module: P::priv
-- protected -> internal --
same module, P::callProt: Same::prot
same module, global grandchild calls prot(): Cannot call internal method M\Same::prot() from outside its module
other module, P::callProt: Cannot call internal method O\Other::prot() from outside its module
other module, O code calls prot(): Other::prot
-- internal -> internal in a nested module --
M code (P::callIntl) on Nested: Cannot call internal method M\N\Nested::intl() from outside its module
M code (P::callIntl) on P: P::intl
