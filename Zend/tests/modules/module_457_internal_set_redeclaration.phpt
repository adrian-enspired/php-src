--TEST--
Modules: internal(set) redeclaration vs protected(set)/private(set), hooks, nested modules
--DESCRIPTION--
Complements module_079/080. Runtime: a set hook on a same-module redeclaration, and on a
same-module widening to public(set), which runs for the module's own writes too; a nested-module
redeclaration keeps internal(set) internal to M. Link time: only M may widen internal(set) to
public(set) (not a nested module, not outside code), protected(set)/private(set) <-> internal(set)
pairs, a promoted constructor, and `internal protected(set)`, which is accepted and leaves only
in-module subclasses able to write.
--FILE--
<?php
module M {
    public class P {
        public internal(set) int $v = 1;
        public function set(int $x) { $this->v = $x; return $this->v; }
    }
    // same module: internal(set) redeclared with a set hook
    public class SameHooked extends P { public internal(set) int $v = 1 { set => $value * 10; } }
    // same module: widened to public(set) with a set hook (only M may widen)
    public class Wide extends P { public int $v = 1 { set => $value * 100; } }
    public module N {
        // nested module keeps internal(set): links
        public class Nested extends \M\P { public internal(set) int $v = 5; }
    }
    public function write(P $p, int $x) { $p->v = $x; return $p->v; }
}

function t(string $label, callable $f): void {
    try { $r = $f(); } catch (Error $e) { $r = $e->getMessage(); }
    echo $label, ": ", $r, "\n";
}
t('same-module hooked, P::set(3)', fn() => (new M\SameHooked)->set(3));
t('same-module hooked, outside write', function () { $o = new M\SameHooked; $o->v = 3; return $o->v; });
t('same-module widened, P::set(3)', fn() => (new M\Wide)->set(3));
t('same-module widened, outside write', function () { $o = new M\Wide; $o->v = 4; return $o->v; });
// a nested redeclaration stays internal(set) to M: M's code writes it, outside code can't
t('nested keeps internal(set), P::set(3)', fn() => (new M\N\Nested)->set(3));
t('nested keeps internal(set), M\write()', fn() => M\write(new M\N\Nested, 4));
t('nested keeps internal(set), outside write', function () { $o = new M\N\Nested; $o->v = 4; return $o->v; });

// Runs $code in a child process (link-time errors are fatal), forwarding the
// opcache settings this test runs under. Returns output, or the fatal message.
function sub(string $code): string {
    $args = ' -d opcache.file_update_protection=0';
    foreach (['opcache.enable', 'opcache.enable_cli', 'opcache.file_cache', 'opcache.file_cache_only',
              'opcache.jit', 'opcache.jit_buffer_size', 'opcache.optimization_level'] as $k) {
        $v = ini_get($k);
        if ($v !== false && $v !== '') $args .= ' -d ' . escapeshellarg("$k=$v");
    }
    $t = tempnam(sys_get_temp_dir(), 'm45');
    file_put_contents("$t.php", "<?php\n" . $code);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n' . $args . ' ' . escapeshellarg("$t.php") . ' 2>&1');
    @unlink("$t.php"); @unlink($t);
    $out = preg_replace('~ in /\S+?(?:\(\d+\) : eval\(\)\'d code)?(?: on line \d+|:\d+)~', '', $out);
    if (preg_match('/^(.*?)(?:PHP )?Fatal error: (?:Uncaught Error: )?([^\n]*)/s', $out, $m)) {
        return (trim($m[1]) !== '' ? trim($m[1]) . ' / ' : '') . 'FATAL: ' . $m[2];
    }
    return trim($out);
}

echo "-- redeclaration rules --\n";
$M = 'module M { public class P { public internal(set) int $v = 1; } ';
foreach ([
    'protected(set) -> internal(set), same'  => 'module M { public class P { public protected(set) int $v = 1; } public class C extends P { public internal(set) int $v = 2; } } class_exists("M\\\\C");',
    'private(set) -> internal(set), same'    => 'module M { public class P { public private(set) int $v = 1; } public class C extends P { public internal(set) int $v = 2; } } class_exists("M\\\\C");',
    'internal(set) -> protected(set), same'  => $M . 'public class C extends P { public protected(set) int $v = 2; } } class_exists("M\\\\C");',
    'internal(set) -> private(set), same'    => $M . 'public class C extends P { public private(set) int $v = 2; } } class_exists("M\\\\C");',
    'internal(set) -> protected(set), other' => $M . '} module O { public class C extends \M\P { public protected(set) int $v = 2; } } class_exists("O\\\\C");',
    'internal(set) -> protected(set), global'=> $M . '} class C extends M\P { public protected(set) int $v = 2; }',
    'internal(set) -> private(set), global'  => $M . '} class C extends M\P { public private(set) int $v = 2; }',
    'global hooked public(set)'             => $M . '} class C extends M\P { public int $v = 1 { set => $value * 100; } }',
    'global get-only virtual'               => $M . '} class C extends M\P { public int $v { get => 42; } }',
    'nested widens to public(set)'          => $M . 'public module N { public class C extends \M\P { public int $v = 2; } } } class_exists("M\\\\N\\\\C");',
    'internal(set) hooked, other keeps internal(set)' => $M . '} module O { public class C extends \M\P { public internal(set) int $v = 1 { set => $value; } } } class_exists("O\\\\C");',
    'promoted internal(set) -> public, global' => 'module M { public class P { public function __construct(public internal(set) int $v = 1) {} } } class C extends M\P { public function __construct(public int $v = 3) {} } echo (new C)->v;',
    'promoted internal(set) -> protected(set), same' => 'module M { public class P { public function __construct(public internal(set) int $v = 1) {} } public class C extends P { public function __construct(public protected(set) int $v = 3) {} } } class_exists("M\\\\C");',
    'internal read + protected(set) declares' => 'module M { public class P { internal protected(set) int $v = 1; } } echo "ok";',
    'internal read + private(set) declares'   => 'module M { public class P { internal private(set) int $v = 1; } } echo "ok";',
    // `internal protected(set)`: writable neither by an outside subclass (read is internal) nor
    // by a module function (set is protected)
    'internal protected(set), outside subclass writes' => 'module M { public class P { internal protected(set) int $v = 1; } } class C extends M\P { public function w() { $this->v = 9; } } (new C)->w();',
    'internal protected(set), module function writes'  => 'module M { public class P { internal protected(set) int $v = 1; } function w(P $p) { $p->v = 9; return $p->v; } } echo M\w(new M\P);',
] as $label => $code) {
    echo $label, ": ", sub($code), "\n";
}
?>
--EXPECT--
same-module hooked, P::set(3): 30
same-module hooked, outside write: Cannot modify internal(set) property M\SameHooked::$v from global scope
same-module widened, P::set(3): 300
same-module widened, outside write: 400
nested keeps internal(set), P::set(3): 3
nested keeps internal(set), M\write(): 4
nested keeps internal(set), outside write: Cannot modify internal(set) property M\N\Nested::$v from global scope
-- redeclaration rules --
protected(set) -> internal(set), same: FATAL: Cannot redeclare M\C::$v as internal(set): internal(set) may only override an internal(set) property (as in class M\P)
private(set) -> internal(set), same: FATAL: Cannot override final property M\P::$v
internal(set) -> protected(set), same: FATAL: Set access level of M\C::$v must be public(set) or internal(set) (as in class M\P)
internal(set) -> private(set), same: FATAL: Set access level of M\C::$v must be public(set) or internal(set) (as in class M\P)
internal(set) -> protected(set), other: FATAL: Set access level of O\C::$v must be public(set) or internal(set) (as in class M\P)
internal(set) -> protected(set), global: FATAL: Set access level of C::$v must be public(set) or internal(set) (as in class M\P)
internal(set) -> private(set), global: FATAL: Set access level of C::$v must be public(set) or internal(set) (as in class M\P)
global hooked public(set): FATAL: Only module M may make internal(set) property M\P::$v public(set)
global get-only virtual: FATAL: Only module M may make internal(set) property M\P::$v public(set)
nested widens to public(set): FATAL: Only module M may make internal(set) property M\P::$v public(set)
internal(set) hooked, other keeps internal(set): FATAL: Cannot override internal(set) property M\P::$v from outside its module
promoted internal(set) -> public, global: FATAL: Only module M may make internal(set) property M\P::$v public(set)
promoted internal(set) -> protected(set), same: FATAL: Set access level of M\C::$v must be public(set) or internal(set) (as in class M\P)
internal read + protected(set) declares: ok
internal read + private(set) declares: ok
internal protected(set), outside subclass writes: FATAL: Cannot access internal module property M\P::$v from outside its module
internal protected(set), module function writes: FATAL: Cannot modify protected(set) property M\P::$v from function M\w()
