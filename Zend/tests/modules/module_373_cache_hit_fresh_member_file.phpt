--TEST--
Modules: a member file compiled for the first time while a cached definition's inline member is declared
--DESCRIPTION--
run1 fills the file cache, touching only M\C (an inline member extending member file Y). run2 is
served from the cache and reaches M\D first: declaring that inline member autoloads member file W,
which run1 never loaded, so W compiles fresh while M's definition came from the cache. W's members
must get the visibility M's claims give them (W and mk() public, X internal) and resolve M's
constants as on an uncached run (run3, opcache off), which run2 must match.
--SKIPIF--
<?php
if (!extension_loaded('Zend OPcache')) die('skip requires opcache');
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
$php = getenv('TEST_PHP_EXECUTABLE');
$dir = __DIR__ . '/mod373_tmp';
$files = [
    'M.php'       => '<?php module M { public Y; public W; public function mk; public const K = 1; internal const J = 2;'
                   . ' public class C extends Y {} public class D extends W {} }',
    'M/Y.php'     => '<?php module M; class Y {}',
    'M/W.php'     => '<?php module M; class W { public function k() { return K + J; } } class X {}'
                   . ' function mk() { return get_class(new X); }',
    'consumer.php' => <<<'PHP'
<?php
spl_autoload_register(function (string $n) {
    $f = __DIR__ . '/' . str_replace('\\', '/', $n) . '.php';
    if (is_file($f)) require $f;
});
function attempt(string $label, callable $fn): void {
    try { $r = $fn(); } catch (Throwable $e) { $r = $e->getMessage(); }
    echo "  ", $label, ": ", $r, "\n";
}
function vis(string $s): string {
    try { return (new ReflectionModule('M'))->getSymbolVisibility($s); } catch (Throwable $e) { return $e->getMessage(); }
}
if (($argv[1] ?? '') === 'c') {
    attempt('M\C', fn() => get_parent_class(new M\C));
    return;
}
attempt('M\D', fn() => get_parent_class(new M\D));
attempt('M\D::k()', fn() => (new M\D)->k());
attempt('visibility W, X, mk', fn() => vis('W') . ', ' . vis('X') . ', ' . vis('mk'));
attempt('M\mk()', fn() => M\mk());
attempt('outside new M\X', fn() => get_class(new M\X));
attempt('outside M\J', fn() => constant('M\J'));
PHP,
];
foreach ($files as $f => $src) {
    @mkdir(dirname("$dir/$f"), 0777, true);
    file_put_contents("$dir/$f", $src);
}
@mkdir("$dir/cache");
$cached = '-d opcache.enable_cli=1 -d opcache.file_cache=' . escapeshellarg("$dir/cache")
        . ' -d opcache.file_cache_only=1 -d opcache.validate_timestamps=0'
        . ' -d opcache.file_update_protection=0';
$run = fn(string $opts, string $arg) => shell_exec(escapeshellarg($php) . ' -n ' . $opts . ' '
    . escapeshellarg("$dir/consumer.php") . ' ' . $arg . ' 2>&1');
echo "run1:\n", $run($cached, 'c');
// run2 must be a cache hit for the definition, and compile W fresh
$cachedFiles = function () use ($dir): array {
    $r = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$dir/cache", FilesystemIterator::SKIP_DOTS)) as $f) {
        $r[] = basename($f->getPathname(), '.bin');
    }
    sort($r);
    return $r;
};
echo "cached after run1: ", implode(', ', array_intersect($cachedFiles(), ['M.php', 'W.php', 'Y.php'])), "\n";
echo "run2:\n", $run($cached, 'd');
echo "run3 (uncached):\n", $run('', 'd');
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/mod373_tmp');
?>
--EXPECT--
run1:
  M\C: M\Y
cached after run1: M.php, Y.php
run2:
  M\D: M\W
  M\D::k(): 3
  visibility W, X, mk: public, internal, public
  M\mk(): M\X
  outside new M\X: Cannot access internal module member "M\X" from outside its module
  outside M\J: Cannot access internal module constant M\J from outside its module
run3 (uncached):
  M\D: M\W
  M\D::k(): 3
  visibility W, X, mk: public, internal, public
  M\mk(): M\X
  outside new M\X: Cannot access internal module member "M\X" from outside its module
  outside M\J: Cannot access internal module constant M\J from outside its module
