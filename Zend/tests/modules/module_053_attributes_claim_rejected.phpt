--TEST--
Modules: attributes are rejected on forward-declared / nested-module members (by design)
--FILE--
<?php
module M {
    #[SomeAttr] public GuestUser;
}
?>
--EXPECTF--
Fatal error: Attributes are not supported on a forward-declared or nested module claim; place them on the member's definition instead in %s on line %d
