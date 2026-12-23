--TEST--
Modules: a nested module definition block takes an unqualified name
--DESCRIPTION--
A nested module is named by its position: `module O { module I {} }` is O\I. A qualified name
on a nested block is a syntax error, as on a top-level block. A body-less claim may be qualified.
--FILE--
<?php
module O { public module A\I { public class C {} } }
?>
--EXPECTF--
Parse error: syntax error, unexpected token "{", expecting ";" in %s on line %d
