--TEST--
Modules: internal interface constants, internal enum members, enums implementing interfaces with internal methods
--DESCRIPTION--
Interface constants may be internal, although PHP otherwise requires public interface
constants. Flagged: an implementing class may narrow a public interface constant to internal,
and an outside implementer may override an internal one (constants are not sealed). Enums may
have internal methods, static methods and constants. An enum implements an interface's
internal method like a class does: same module ok, outside rejected, and the nested-module
dispatch denial applies to enums too. `internal case` produces a property-related message.
--FILE--
<?php
module M {
    // interface constants: vanilla requires public; internal is accepted
    public interface I { internal const K = 1; public const L = 2; }
    public class Impl implements I { public static function k() { return self::K; } }
    // flagged: public interface constant narrowed to internal in an implementing class
    public class Narrow implements I { internal const L = 3; }

    public interface F { internal function f(); }
    public enum E implements F {
        case A;
        internal const C = 'c';
        internal function f() { return 'E::f'; }
        internal static function s() { return 'E::s'; }
        public function viaThis() { return $this->f() . '/' . self::s() . '/' . self::C; }
    }
    public enum EPub implements F { case A; public function f() { return 'EPub::f'; } }
    public function call(F $x) { return $x->f(); }

    internal trait T { internal function tf() { return 'T::tf'; } }
    public enum EUsesT { use T; case A; public function g() { return $this->tf(); } }

    public module N {
        public enum NE implements \M\F { case A; internal function f() { return 'NE::f'; } }
    }
}

function t(string $label, callable $f): void {
    try { $r = $f(); } catch (Error $e) { $r = $e->getMessage(); }
    echo $label, ": ", $r, "\n";
}
echo "-- interface constants --\n";
t('M\Impl::k() (self::K inside module)', fn() => M\Impl::k());
t('outside M\I::K', fn() => M\I::K);
t('outside M\Impl::K', fn() => M\Impl::K);
t('outside M\Narrow::L', fn() => M\Narrow::L);
t('outside M\I::L', fn() => M\I::L);

echo "-- enum members --\n";
t('E::A->viaThis()', fn() => M\E::A->viaThis());
t('outside E::A->f()', fn() => M\E::A->f());
t('outside E::s()', fn() => M\E::s());
t('outside E::C', fn() => M\E::C);
t('M\call(E::A)', fn() => M\call(M\E::A));
t('M\call(EPub::A)', fn() => M\call(M\EPub::A));
t('outside EPub::A->f()', fn() => M\EPub::A->f());
t('EUsesT::A->g()', fn() => M\EUsesT::A->g());
// flagged: nested-module enum implementing M's internal method; M's own call denied
t('M\call(N\NE::A)', fn() => M\call(M\N\NE::A));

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

echo "-- link-time --\n";
foreach ([
    'vanilla: protected interface const' => 'interface I { protected const K = 1; }',
    'global implementer reads inherited internal iface const' => 'module M { public interface I { internal const K = 1; } } class C implements M\I { public static function k() { return self::K; } } echo C::k();',
    // flagged: an internal interface constant is not sealed (unlike internal methods/properties)
    'global implementer overrides internal iface const' => 'module M { public interface I { internal const K = 1; } } class C implements M\I { public const K = 2; } echo C::K;',
    'other module implementer overrides internal iface const' => 'module M { public interface I { internal const K = 1; } } module O { public class C implements \M\I { internal const K = 2; public static function k() { return self::K; } } } echo O\C::k();',
    'other-module enum implements iface with internal method' => 'module M { public interface F { internal function f(); } } module O { public enum E implements \M\F { case A; public function f() {} } } class_exists("O\\\\E");',
    'global enum implements iface with internal method' => 'module M { public interface F { internal function f(); } } enum E implements M\F { case A; public function f() {} }',
    'global enum implements internal interface' => 'module M { internal interface I {} } enum E implements M\I { case A; }',
    'internal enum case' => 'module M { public enum E { internal case A; } }',
    'internal __invoke on enum' => 'module M { public enum E { case A; internal function __invoke() {} } } echo "declared";',
] as $label => $code) {
    echo $label, ": ", sub($code), "\n";
}
?>
--EXPECT--
-- interface constants --
M\Impl::k() (self::K inside module): 1
outside M\I::K: Cannot access internal module constant M\I::K from outside its module
outside M\Impl::K: Cannot access internal module constant M\Impl::K from outside its module
outside M\Narrow::L: Cannot access internal module constant M\Narrow::L from outside its module
outside M\I::L: 2
-- enum members --
E::A->viaThis(): E::f/E::s/c
outside E::A->f(): Cannot call internal method M\E::f() from outside its module
outside E::s(): Cannot call internal method M\E::s() from outside its module
outside E::C: Cannot access internal module constant M\E::C from outside its module
M\call(E::A): E::f
M\call(EPub::A): EPub::f
outside EPub::A->f(): EPub::f
EUsesT::A->g(): T::tf
M\call(N\NE::A): Cannot call internal method M\N\NE::f() from outside its module
-- link-time --
vanilla: protected interface const: FATAL: Access type for interface constant I::K must be public
global implementer reads inherited internal iface const: FATAL: Cannot access internal module constant C::K from outside its module
global implementer overrides internal iface const: 2
other module implementer overrides internal iface const: 2
other-module enum implements iface with internal method: FATAL: Cannot override internal method M\F::f() from outside its module
global enum implements iface with internal method: FATAL: Cannot override internal method M\F::f() from outside its module
global enum implements internal interface: FATAL: Cannot access internal module member "M\I" from outside its module
internal enum case: FATAL: An internal property must have a type: before a variable, "internal" is the type Internal (write "internal mixed $x" for an untyped internal property, or "public Internal $x")
internal __invoke on enum: Warning: The magic method M\E::__invoke() must have public visibility
declared
