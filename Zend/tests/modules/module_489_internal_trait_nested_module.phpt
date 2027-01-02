--TEST--
Modules: an internal trait is usable only by its own module, not by a module nested in it
--FILE--
<?php
module M {
    internal trait T { public function hello(): string { return 'hello'; } }
    public class Own { use T; }
    public module N {
        public class Nested { use \M\T; }
    }
}

namespace {
    echo (new M\Own)->hello(), "\n";
    try {
        new M\N\Nested();
    } catch (Error $e) {
        echo get_class($e), ": ", $e->getMessage(), "\n";
    }
}
?>
--EXPECT--
hello
Error: Only module M may use internal trait M\T
