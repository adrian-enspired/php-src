--TEST--
Modules: a public interface with an internal method/property can only be implemented inside its module (or a nested one)
--DESCRIPTION--
A public interface may declare `internal function f();` (and an internal hooked property).
The declaration is accepted, unlike a public trait with internal members. Classes in the same
module or a nested module can implement it. Anywhere else (sibling or other module, global code)
the implementation fails when the class is linked, with "Cannot override internal method". An
abstract outside class links, but no concrete descendant of it can.
Flagged in the test: (a) protected/private implementations get "must be public", although an
internal implementation is accepted. (b) An internal implementation in a nested module links,
but the declaring module then cannot call it through the interface.
--FILE--
<?php
// Runs $code in a child process (link-time errors are fatal; an inline member links on its
// first lookup, so cases that only declare one touch it with class_exists()), forwarding the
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

// M declares a PUBLIC interface with an internal method; $in is more code inside M.
function I(string $in = '', string $after = ''): string {
    return 'module M { public interface I { internal function f(); } public function call(I $i) { return $i->f(); } ' . $in . ' } ' . $after;
}

echo "-- declaration --\n";
echo sub(I('', 'echo "declared";')), "\n";

echo "-- (i) same module --\n";
echo sub(I('public class C implements I { internal function f() { return "C"; } }', 'echo M\call(new M\C);')), "\n";
echo sub(I('public class C implements I { public function f() { return "C"; } }', 'echo M\call(new M\C), (new M\C)->f();')), "\n";
// flagged: message says "must be public" although an internal implementation is accepted
echo sub(I('public class C implements I { protected function f() {} }', 'class_exists("M\\\\C");')), "\n";

echo "-- (ii) nested module --\n";
echo sub(I('public module N { public class C implements \M\I { public function f() { return "N"; } } }', 'echo M\call(new M\N\C);')), "\n";
// flagged: the nested internal implementation links, but M's own call through I is then denied
echo sub(I('public module N { public class C implements \M\I { internal function f() { return "N"; } } }', 'echo "linked"; echo M\call(new M\N\C);')), "\n";

echo "-- (iii) sibling / other module --\n";
echo sub('module M { public module A { public interface I { internal function f(); } } public module B { public class C implements \M\A\I { public function f() {} } } } class_exists("M\\\\B\\\\C");'), "\n";
echo sub(I('', 'module O { public class C implements \M\I { public function f() {} } } class_exists("O\\\\C");')), "\n";
echo sub(I('', 'module O { public class C implements \M\I { internal function f() {} } } class_exists("O\\\\C");')), "\n";

echo "-- (iv) global --\n";
echo sub(I('', 'class C implements M\I { public function f() {} }')), "\n";
echo sub(I('', 'class C implements M\I {}')), "\n";
echo sub(I('', 'abstract class C implements M\I {} echo "abstract ok";')), "\n";
echo sub(I('', 'abstract class C implements M\I {} class D extends C { public function f() {} }')), "\n";
echo sub(I('', 'eval("class C implements M\\I { public function f() {} }");')), "\n";

echo "-- internal hooked interface property --\n";
$P = 'module M { public interface I { internal int $p { get; } } ';
echo sub($P . '} echo "declared";'), "\n";
echo sub($P . 'public class C implements I { internal int $p = 1; } } echo "same ok";'), "\n";
echo sub($P . '} class C implements M\I { public int $p = 1; }'), "\n";
?>
--EXPECT--
-- declaration --
declared
-- (i) same module --
C
CC
FATAL: Access level to M\C::f() must be public (as in class M\I)
-- (ii) nested module --
N
linked / FATAL: Cannot call internal method M\N\C::f() from outside its module
-- (iii) sibling / other module --
FATAL: Cannot override internal method M\A\I::f() from outside its module
FATAL: Cannot override internal method M\I::f() from outside its module
FATAL: Cannot override internal method M\I::f() from outside its module
-- (iv) global --
FATAL: Cannot override internal method M\I::f() from outside its module
FATAL: Class C contains 1 abstract method and must therefore be declared abstract or implement the remaining method (M\I::f)
abstract ok
FATAL: Cannot override internal method M\I::f() from outside its module
FATAL: Cannot override internal method M\I::f() from outside its module
-- internal hooked interface property --
declared
same ok
FATAL: Cannot override internal property M\I::$p from outside its module
