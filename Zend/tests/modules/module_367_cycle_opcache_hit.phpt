--TEST--
Modules: on an opcache cache hit, a definition's claims are missing while its inline members are declared
--DESCRIPTION--
On a cache hit the compiler does not run, so a module's claims, member names and member-name map
are registered only by its ZEND_DECLARE_MODULE op. The op is moved to the start of the file, ahead
of the definition's inline members and of any code before the definition, so the claims are in
place before anything in the file runs, as on a fresh compile. A membership declaration's op comes
after the file's definitions' ops: it may throw (loading its module), and must not keep them from
running.

run1 compiles (fills the file cache); run2 is served from it, and must print the same:
 - A/B: definitions loading each other (see module_362): B's inline member extends A\Y, public
   by A's claim.
 - K: module-introduced load cycle (see module_364).
 - O: the same through a nested module (see module_365); the nested definition's claims survive
   the membership declaration before it throwing.
 - D: an inline member extends its own module's member name (`as` alias).
 - E: code before a definition block sees the module's claims.
--SKIPIF--
<?php
if (!extension_loaded('Zend OPcache')) die('skip requires opcache');
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
$php = getenv('TEST_PHP_EXECUTABLE');
$dir = __DIR__ . '/mod367_tmp';
$files = [
    'A.php'         => '<?php
module A { public Y; public class C extends \\B\\X {} }
',
    'A/Y.php'       => '<?php module A; class Y {}',
    'B.php'         => '<?php
module B { public X; public class Z extends \\A\\Y {} }
',
    'B/X.php'       => '<?php module B; class X {}',
    'K.php'         => '<?php
module K { public Y; public I; public class C extends Y {} }
',
    'K/I.php'       => '<?php module K; interface I {}',
    'K/Y.php'       => '<?php module K; class Y implements I {}',
    'O.php'         => '<?php
module O { public Inner; public class A extends Inner\\B {} }
',
    'O/Inner.php'   => "<?php\nmodule O;\nmodule Inner { public B; }",
    'O/Inner/B.php' => '<?php module O\Inner; class B implements \Countable { public function count(): int { return 1; } }',
    'D.php'         => '<?php
module D { public Sub\\Y as Y2; public class E extends Y2 {} }
',
    'D/Sub/Y.php'   => "<?php\nmodule D;\nnamespace module::Sub;\nclass Y {}",
    'E.php'         => '<?php
namespace {
    $GLOBALS["ev"] = (new ReflectionModule("E"))->getSymbolVisibility("Z");
}

 module E { public Z; }
',
    'E/Z.php'       => '<?php module E; class Z {}',
    'consumer.php'  => <<<'PHP'
<?php
spl_autoload_register(function (string $n) {
    $f = __DIR__ . '/' . str_replace('\\', '/', $n) . '.php';
    if (is_file($f)) require $f;
});
function attempt(string $label, callable $fn): void {
    try { $r = $fn(); } catch (Throwable $e) { $r = $e->getMessage(); }
    echo "  ", $label, ": ", $r, "\n";
}
function vis(string $m, string $s): string {
    try { return (new ReflectionModule($m))->getSymbolVisibility($s); } catch (Throwable $e) { return $e->getMessage(); }
}
attempt('A\C', fn() => get_class(new A\C));
attempt('A\Y', fn() => get_class(new A\Y) . ' (' . vis('A', 'Y') . ')');
attempt('K\Y', fn() => get_class(new K\Y));
attempt('K\Y again', fn() => get_class(new K\Y) . ' (' . vis('K', 'Y') . ')');
attempt('O\Inner\B', fn() => count(new O\Inner\B));
attempt('O\Inner\B again', fn() => count(new O\Inner\B) . ' (' . vis('O', 'Inner') . ')');
attempt('D\E', fn() => get_parent_class(new D\E));
attempt('D\Y2', fn() => get_class(new D\Y2));
attempt('E\Z', fn() => get_class(new E\Z) . ' (before the block: ' . $GLOBALS['ev'] . ')');
PHP,
];
foreach ($files as $f => $src) {
    @mkdir(dirname("$dir/$f"), 0777, true);
    file_put_contents("$dir/$f", $src);
}
@mkdir("$dir/cache");
$opts = '-d opcache.enable_cli=1 -d opcache.file_cache=' . escapeshellarg("$dir/cache")
      . ' -d opcache.file_cache_only=1 -d opcache.validate_timestamps=0'
      . ' -d opcache.file_update_protection=0';
$cmd = escapeshellarg($php) . ' -n ' . $opts . ' ' . escapeshellarg("$dir/consumer.php") . ' 2>&1';
echo "run1:\n", shell_exec($cmd);
// Run 2 must be served from the file cache: replace every source, so a recompile prints "recompiled".
$sources = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $src) {
    if (str_contains($src->getPathname(), '/cache/') || !preg_match('/\.(php|inc)$/', $src->getFilename())) continue;
    $sources[$src->getPathname()] = file_get_contents($src->getPathname());
    file_put_contents($src->getPathname(), "<?php echo 'recompiled ', basename(__FILE__), \"\\n\";");
}
echo "run2:\n", shell_exec($cmd);
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/mod367_tmp');
?>
--EXPECT--
run1:
  A\C: A\C
  A\Y: A\Y (public)
  K\Y: K\Y
  K\Y again: K\Y (public)
  O\Inner\B: 1
  O\Inner\B again: 1 (public)
  D\E: D\Sub\Y
  D\Y2: D\Sub\Y
  E\Z: E\Z (before the block: public)
run2:
  A\C: A\C
  A\Y: A\Y (public)
  K\Y: K\Y
  K\Y again: K\Y (public)
  O\Inner\B: 1
  O\Inner\B again: 1 (public)
  D\E: D\Sub\Y
  D\Y2: D\Sub\Y
  E\Z: E\Z (before the block: public)
