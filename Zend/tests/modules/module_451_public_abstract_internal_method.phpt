--TEST--
Modules: a public abstract class with an internal abstract method/hook: who may extend it, and where it fails
--DESCRIPTION--
`internal abstract function g();` and `internal abstract int $p { get; }` on a public abstract
class. Same and nested modules may implement them. Other modules and global code fail when the
subclass is linked ("Cannot override internal ..."); an outside abstract subclass links.
Flagged: an internal override in a nested module links, but the parent's own (module M) call
of it is then denied at runtime.
--FILE--
<?php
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

// M declares a PUBLIC abstract class with an internal abstract method / hooked property.
function A(string $in = '', string $after = ''): string {
    return 'module M { public abstract class A { internal abstract function g(); public function run() { return $this->g(); } } ' . $in . ' } ' . $after;
}
function H(string $in = '', string $after = ''): string {
    return 'module M { public abstract class A { internal abstract int $p { get; } public function read() { return $this->p; } } ' . $in . ' } ' . $after;
}

echo "-- method: declaration --\n";
echo sub(A('', 'echo "declared";')), "\n";
echo "-- method: (i) same module --\n";
echo sub(A('public class C extends A { internal function g() { return "C"; } }', 'echo (new M\C)->run();')), "\n";
echo sub(A('public class C extends A { public function g() { return "C"; } }', 'echo (new M\C)->run(), (new M\C)->g();')), "\n";
echo "-- method: (ii) nested module --\n";
echo sub(A('public module N { public class C extends \M\A { public function g() { return "N"; } } }', 'echo (new M\N\C)->run();')), "\n";
// flagged: links, then A::run() (module M) may not call the nested override
echo sub(A('public module N { public class C extends \M\A { internal function g() { return "N"; } } }', 'echo "linked"; echo (new M\N\C)->run();')), "\n";
echo "-- method: (iii) other module --\n";
echo sub(A('', 'module O { public class C extends \M\A { public function g() {} } } class_exists("O\\\\C");')), "\n";
echo sub(A('', 'module O { public class C extends \M\A { internal function g() {} } } class_exists("O\\\\C");')), "\n";
echo "-- method: (iv) global --\n";
echo sub(A('', 'class C extends M\A { public function g() {} }')), "\n";
echo sub(A('', 'class C extends M\A {}')), "\n";
echo sub(A('', 'abstract class C extends M\A {} echo "abstract ok";')), "\n";

echo "-- hook --\n";
echo sub(H('', 'echo "declared";')), "\n";
echo sub(H('public class C extends A { internal int $p { get => 7; } }', 'echo (new M\C)->read();')), "\n";
echo sub(H('public class C extends A { public int $p = 8; }', 'echo (new M\C)->read(), (new M\C)->p;')), "\n";
// flagged: same nested-module dispatch break as for methods
echo sub(H('public module N { public class C extends \M\A { internal int $p { get => 9; } } }', 'echo "linked"; echo (new M\N\C)->read();')), "\n";
echo sub(H('', 'module O { public class C extends \M\A { public int $p = 1; } } class_exists("O\\\\C");')), "\n";
echo sub(H('', 'class C extends M\A { public int $p { get => 1; } }')), "\n";
?>
--EXPECT--
-- method: declaration --
declared
-- method: (i) same module --
C
CC
-- method: (ii) nested module --
N
linked / FATAL: Cannot call internal method M\N\C::g() from outside its module
-- method: (iii) other module --
FATAL: Cannot override internal method M\A::g() from outside its module
FATAL: Cannot override internal method M\A::g() from outside its module
-- method: (iv) global --
FATAL: Cannot override internal method M\A::g() from outside its module
FATAL: Class C contains 1 abstract method and must therefore be declared abstract or implement the remaining method (M\A::g)
abstract ok
-- hook --
declared
7
88
linked / FATAL: Cannot access internal module property M\N\C::$p from outside its module
FATAL: Cannot override internal property M\A::$p from outside its module
FATAL: Cannot override internal property M\A::$p from outside its module
