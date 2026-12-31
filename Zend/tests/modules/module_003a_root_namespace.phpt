--TEST--
Modules: a module file cannot contain a namespace statement; the module is named in full
--DESCRIPTION--
A module definition block takes its full name (`module X\Y\Outer\Inner {}`). A module file has
no namespace statement: code outside module blocks goes in namespace {} blocks.
--FILE--
<?php
namespace X\Y;
module Outer\Inner { public class C {} }
?>
--EXPECTF--
Fatal error: A module file cannot contain a namespace statement ("namespace X\Y;"); use a namespace {} block, or name the module in full in %s on line %d
