--TEST--
Modules: attributes are rejected on a claim; they belong on the member's definition
--FILE--
<?php
module M {
    #[SomeAttr] public GuestUser;
}
?>
--EXPECTF--
Fatal error: Attributes are not supported on a module's forward declaration; place them on the member's definition instead in %s on line %d
