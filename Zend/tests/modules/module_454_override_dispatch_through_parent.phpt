--TEST--
Modules: which implementation runs, and who may call it, after an internal override (in-process)
--DESCRIPTION--
P's own code dispatching to a redeclared member. A private member of P that a subclass shadows
with an `internal` one is still P's own, in any module (as for vanilla private -> public). An
internal member redeclared in a nested module stays internal to the declaring module M, so P's
code reaches the override. (protected -> internal is a link error: see module_453.)
--FILE--
<?php
module M {
    public class P {
        private function priv() { return 'P::priv'; }
        internal function intl() { return 'P::intl'; }
        public function callPriv() { return $this->priv(); }
        public function callIntl() { return $this->intl(); }
    }
    public class Same extends P {
        internal function priv() { return 'Same::priv'; }
    }
    public module N {
        public class Nested extends \M\P {
            internal function intl() { return 'Nested::intl'; }
        }
    }
    public function callIntl(P $p) { return $p->intl(); }
}

module O {
    public class Other extends \M\P {
        internal function priv() { return 'Other::priv'; }
    }
    public class OtherPub extends \M\P {
        public function priv() { return 'OtherPub::priv'; }
    }
    public function callPriv(Other $o) { return $o->priv(); }
}

namespace {
    function t(string $label, callable $f): void {
        try { $r = $f(); } catch (Error $e) { $r = $e->getMessage(); }
        echo $label, ": ", $r, "\n";
    }

    echo "-- private shadowing (P::callPriv reaches P::priv) --\n";
    t('vanilla private->public, other module', fn() => (new O\OtherPub)->callPriv());
    t('private->internal, same module', fn() => (new M\Same)->callPriv());
    t('private->internal, other module', fn() => (new O\Other)->callPriv());
    t('other module, O code calls priv()', fn() => O\callPriv(new O\Other));
    t('global code calls Other::priv()', fn() => (new O\Other)->priv());

    echo "-- internal -> internal in a nested module --\n";
    t('M code (P::callIntl) on Nested', fn() => (new M\N\Nested)->callIntl());
    t('M function on Nested', fn() => M\callIntl(new M\N\Nested));
    t('M code (P::callIntl) on P', fn() => (new M\P)->callIntl());
    t('global code on Nested', fn() => (new M\N\Nested)->intl());
}
--EXPECT--
-- private shadowing (P::callPriv reaches P::priv) --
vanilla private->public, other module: P::priv
private->internal, same module: P::priv
private->internal, other module: P::priv
other module, O code calls priv(): Other::priv
global code calls Other::priv(): Cannot call internal method O\Other::priv() from outside its module
-- internal -> internal in a nested module --
M code (P::callIntl) on Nested: Nested::intl
M function on Nested: Nested::intl
M code (P::callIntl) on P: P::intl
global code on Nested: Cannot call internal method M\N\Nested::intl() from outside its module
