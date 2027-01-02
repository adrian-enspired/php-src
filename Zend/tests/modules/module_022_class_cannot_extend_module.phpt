--TEST--
Modules: a class cannot extend a module (compile-time error)
--FILE--
<?php
module Payments {
    public const MODE = "live";
}
namespace { class MyGateway extends Payments {} }
?>
--EXPECTF--
Fatal error: Class MyGateway cannot extend module Payments in %s on line %d
