--TEST--
Modules: visibility is optional inside a module block and defaults to public
--DESCRIPTION--
Inside a `module { }` block a member with no visibility keyword defaults to public — for
every member kind: class, interface, trait, enum, module-level const / static function /
static property, a nested module, and a body-less claim. `internal` must still be written
explicitly, and an explicit internal member stays gated from outside. (Unclaimed split-file
symbols default to internal instead — that boundary is exercised in module_048.)
--FILE--
<?php
module M {
    class A {}
    interface I {}
    trait T { public function hi(): string { return "hi"; } }
    enum E: int { case One = 1; }
    const K = 41;
    static function f(): int { return 42; }
    static int $p = 43;
    module Inner { class G {} }
    internal class X {}
    public class B {}
}

$a = new M::A();
var_dump($a instanceof M::A);
class Impl implements M::I {}
var_dump(new Impl() instanceof M::I);
class UsesT { use M::T; }
echo (new UsesT())->hi(), "\n";
echo M::E::One->value, "\n";

echo M::K, " ", M::f(), " ", M::$p, "\n";

var_dump(new M::Inner::G() instanceof M::Inner::G);

$r = new ReflectionModule("M");
echo $r->getSymbolVisibility("M::A"), " ", $r->getSymbolVisibility("M::X"), "\n";
var_dump((new ReflectionClass("M::A"))->isModuleInternal());

try { new M::X(); echo "X LEAK\n"; }
catch (\Error $e) { echo $e->getMessage(), "\n"; }
?>
--EXPECT--
bool(true)
bool(true)
hi
1
41 42 43
bool(true)
public internal
bool(false)
Cannot access internal module member "M::X" from outside its module
