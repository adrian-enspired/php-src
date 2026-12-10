--TEST--
Modules: every way of reaching a method applies the internal check
--FILE--
<?php
module M {
    public class C {
        internal static function s() { return "s"; }
        internal function i() { return "i"; }
        public function __call($n, $a) { return "__call($n)"; }
        public static function inside() {
            $f = C::s(...);
            return $f() . ',' . (new C)->i() . ',' . implode(' ', get_class_methods(C::class));
        }
    }
    public class D {
        internal static function s() { return "s"; }
    }
}

class K { const F = M\D::s(...); }

// First-class callable in a constant expression.
try { K::F; echo "const fcc: allowed\n"; }
catch (\Error $e) { echo "const fcc: ", $e->getMessage(), "\n"; }

// A denied method falls back to __call, like a private one.
echo "call: ", (new M\C)->i(), "\n";
echo "callable: ", call_user_func([new M\C, 'i']), "\n";

// Listed only where it can be called.
echo "outside: ", implode(' ', get_class_methods(M\C::class)), "\n";
echo "inside: ", M\C::inside(), "\n";
?>
--EXPECT--
const fcc: Cannot call internal method M\D::s() from outside its module
call: __call(i)
callable: __call(i)
outside: __call inside
inside: s,i,s i __call inside
