--TEST--
Modules: static access respects internal (internal member class, and a member's internal method)
--FILE--
<?php
module M {
    internal class Secret {
        public static function s(): string { return "x"; }
    }
    public class Pub {
        internal static function priv(): string { return "p"; }
        public static function ok(): string { return "ok"; }
    }
}

namespace {
    echo M\Pub::ok(), "\n";

    echo "internal class: ";
    try { M\Secret::s(); echo "LEAK\n"; } catch (\Error $e) { echo "blocked\n"; }

    echo "internal method: ";
    try { M\Pub::priv(); echo "LEAK\n"; } catch (\Error $e) { echo "blocked\n"; }
}
--EXPECT--
ok
internal class: blocked
internal method: blocked
