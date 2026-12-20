--TEST--
Modules: `module`/`internal` followed by a word that can follow a name stay identifiers
--DESCRIPTION--
The scanner reads `module`/`internal` as keywords only before a name; each word that can
follow a class, constant or method name is excluded. A keyword added to that position
needs adding to the scanner's list and here.
--FILE--
<?php
namespace A {
    interface I {}
    class Base {}
    class module extends Base {}
    class internal implements I {}
    trait T { function module() { return 'T::module'; } function internal() { return 'T::internal'; } }
    trait U { function module() { return 'U'; } function internal() { return 'U'; } }
    class Uses { use T, U { T::module insteadof U; T::internal insteadof U; } }
    class Aliases { use T { module as m2; internal as i2; } }
    const module = true;
    const internal = false;

    echo "extends:    ", get_parent_class(new module), "\n";
    echo "implements: ", implode(',', class_implements(new internal)), "\n";
    echo "insteadof:  ", (new Uses)->module(), ' ', (new Uses)->internal(), "\n";
    echo "as:         ", (new Aliases)->m2(), ' ', (new Aliases)->i2(), "\n";
    echo "and:        ", var_export(module and internal, true), ' ', var_export(internal and module, true), "\n";
    echo "or:         ", var_export(module or internal, true), ' ', var_export(internal or module, true), "\n";
    echo "xor:        ", var_export(module xor internal, true), ' ', var_export(internal xor module, true), "\n";
    $m = new module;
    echo "instanceof: ", var_export($m instanceof module, true), ' ', var_export(module instanceof Base, true), ' ', var_export(internal instanceof Base, true), "\n";
}
?>
--EXPECT--
extends:    A\Base
implements: A\I
insteadof:  T::module T::internal
as:         T::module T::internal
and:        false false
or:         true true
xor:        true true
instanceof: true false false
