--TEST--
Modules: a nested module definition block may take a qualified name, relative to its parent
--DESCRIPTION--
`module O { module A\I {} }` defines O\A\I; its parent module is O.
--FILE--
<?php
module O { public module A\I { public class C {} } }

namespace {
    var_dump(new O\A\I\C);
    var_dump((new ReflectionModule('O\A\I'))->getParentModule()->name);
}
?>
--EXPECT--
object(O\A\I\C)#1 (0) {
}
string(1) "O"
