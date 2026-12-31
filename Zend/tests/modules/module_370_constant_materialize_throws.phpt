--TEST--
Modules: a module constant whose evaluation or loading throws leaves the fetch well-formed
--DESCRIPTION--
Reading an inline module constant materializes it on first lookup. When that throws (its value
refers to an undefined constant, or the autoloader throws while loading the module), the
FETCH_CONSTANT result must still be initialized for exception handling. A later fetch tries
again and throws the same error (no cached miss). defined() evaluates it too and throws, as defined("A::K") does for a class constant.
--FILE--
<?php
module M { public const K = \NOPE . "x"; }

namespace {
    for ($i = 0; $i < 2; $i++) {
        try { echo \M\K, "\n"; } catch (Error $e) { echo get_class($e), ": ", $e->getMessage(), "\n"; }
    }
    try { echo defined('M\K') ? "defined\n" : "not defined\n"; } catch (Error $e) { echo $e->getMessage(), "\n"; }

    spl_autoload_register(function (string $n) {
        if ($n === 'Thrower') throw new RuntimeException("autoload $n failed");
    });
    for ($i = 0; $i < 2; $i++) {
        try { echo \Thrower\K, "\n"; } catch (Throwable $e) { echo get_class($e), ": ", $e->getMessage(), "\n"; }
    }
}
--EXPECT--
Error: Undefined constant "NOPE"
Error: Undefined constant "NOPE"
Undefined constant "NOPE"
RuntimeException: autoload Thrower failed
RuntimeException: autoload Thrower failed
