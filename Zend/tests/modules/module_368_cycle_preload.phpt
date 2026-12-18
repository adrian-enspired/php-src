--TEST--
Modules: definitions that load each other during preloading
--DESCRIPTION--
The preload script autoloads A\C, whose definitions load each other (see module_362): every class
links during preload, and a request sees A\Y public and B's inline member declared, with the
registry rebuilt from the preloaded claims. K (see module_364) also preloads: inline members are
declared on first lookup, and those still pending when the preload script ends are declared then,
while what they load is still being preloaded.
--SKIPIF--
<?php
if (!extension_loaded('Zend OPcache')) die('skip requires opcache');
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
if (function_exists('posix_geteuid') && posix_geteuid() == 0) die('skip preloading as root needs opcache.preload_user');
?>
--FILE--
<?php
$php = getenv('TEST_PHP_EXECUTABLE');
$dir = __DIR__ . '/mod368_tmp';
$loader = <<<'PHP'
spl_autoload_register(function (string $n) {
    $f = __DIR__ . '/' . str_replace('\\', '/', $n) . '.php';
    if (is_file($f)) require $f;
});
PHP;
$files = [
    'A.php'       => '<?php module A { public Y; public class C extends \B\X {} }',
    'A/Y.php'     => '<?php module A; class Y {}',
    'B.php'       => '<?php module B { public X; public class Z extends \A\Y {} }',
    'B/X.php'     => '<?php module B; class X {}',
    'K.php'       => '<?php module K { public Y; public I; public class C extends Y {} }',
    'K/I.php'     => '<?php module K; interface I {}',
    'K/Y.php'     => '<?php module K; class Y implements I {}',
    'preload.php' => "<?php\n$loader\n" . <<<'PHP'
new A\C;
try { new K\Y; } catch (Error $e) { echo "preload: ", $e->getMessage(), "\n"; }
PHP,
    'consumer.php' => "<?php\n$loader\n" . <<<'PHP'
function attempt(string $label, callable $fn): void {
    try { $r = $fn(); } catch (Throwable $e) { $r = $e->getMessage(); }
    echo $label, ": ", $r, "\n";
}
attempt('A\C', fn() => get_class(new A\C) . ' < ' . get_parent_class('A\C'));
attempt('B\Z', fn() => get_class(new B\Z) . ' < ' . get_parent_class('B\Z'));
attempt('A\Y', fn() => (new ReflectionModule('A'))->getSymbolVisibility('Y'));
attempt('K\Y', fn() => get_class(new K\Y) . ' (' . (new ReflectionModule('K'))->getSymbolVisibility('Y') . ')');
attempt('K\C', fn() => get_class(new K\C));
PHP,
];
foreach ($files as $f => $src) {
    @mkdir(dirname("$dir/$f"), 0777, true);
    file_put_contents("$dir/$f", $src);
}
echo shell_exec(escapeshellarg($php) . ' -n -d opcache.enable_cli=1 -d opcache.preload=' . escapeshellarg("$dir/preload.php")
    . ' ' . escapeshellarg("$dir/consumer.php") . ' 2>&1');
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/mod368_tmp');
?>
--EXPECTF--
A\C: A\C < B\X
B\Z: B\Z < A\Y
A\Y: public
K\Y: K\Y (public)
K\C: K\C
