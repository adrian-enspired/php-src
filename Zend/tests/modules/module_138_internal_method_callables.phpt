--TEST--
Modules: an internal method is gated on every callable-resolution route, not only VM call opcodes
--FILE--
<?php
module M {
    public class C {
        internal function inst(): string { return "inst"; }
        internal static function stat(): string { return "stat"; }
        public function ok(): string { return "ok"; }

        public static function insideRoutes(C $c): string {
            return implode(",", [
                call_user_func([$c, "inst"]),
                call_user_func("M\C::stat"),
                array_map([$c, "inst"], [1])[0],
                (\Closure::fromCallable([$c, "inst"]))(),
                is_callable([$c, "inst"]) ? "callable" : "NOT-callable",
            ]);
        }
    }
}

namespace {
    $c = new M\C();

    function deny(string $label, callable $fn): void {
        try {
            printf("%-34s LEAKED %s\n", $label, var_export($fn(), true));
        } catch (\Throwable $e) {
            printf("%-34s DENIED\n", $label);
        }
    }

    var_dump($c->ok());

    deny('$c->inst()',                    fn() => $c->inst());
    deny('[$c,"inst"]()',                 fn() => [$c,"inst"]());
    deny('["M\C","stat"]()',             fn() => ["M\C","stat"]());
    deny('$f="M\C::stat"; $f()',         function () { $f = "M\C::stat"; return $f(); });

    deny('call_user_func([$c,"inst"])',   fn() => call_user_func([$c,"inst"]));
    deny('call_user_func("M\C::stat")',  fn() => call_user_func("M\C::stat"));
    deny('call_user_func_array(...)',     fn() => call_user_func_array([$c,"inst"], []));
    deny('array_map([$c,"inst"],[1])',    fn() => array_map([$c,"inst"], [1]));
    deny('array_map("M\C::stat",[1])',   fn() => array_map("M\C::stat", [1]));
    deny('Closure::fromCallable([...])',  fn() => (Closure::fromCallable([$c,"inst"]))());
    deny('Closure::fromCallable("...")',  fn() => (Closure::fromCallable("M\C::stat"))());

    deny('$c->inst(...)',                 fn() => ($c->inst(...))());

    var_dump(is_callable([$c, "inst"]));
    var_dump(is_callable("M\C::stat"));
    var_dump(is_callable(["M\C", "stat"]));

    var_dump(is_callable("M\C::stat", true));

    $cls = "M\C";
    echo $cls::insideRoutes($c), "\n";
}
--EXPECT--
string(2) "ok"
$c->inst()                         DENIED
[$c,"inst"]()                      DENIED
["M\C","stat"]()                   DENIED
$f="M\C::stat"; $f()               DENIED
call_user_func([$c,"inst"])        DENIED
call_user_func("M\C::stat")        DENIED
call_user_func_array(...)          DENIED
array_map([$c,"inst"],[1])         DENIED
array_map("M\C::stat",[1])         DENIED
Closure::fromCallable([...])       DENIED
Closure::fromCallable("...")       DENIED
$c->inst(...)                      DENIED
bool(false)
bool(false)
bool(false)
bool(true)
inst,stat,inst,inst,callable
