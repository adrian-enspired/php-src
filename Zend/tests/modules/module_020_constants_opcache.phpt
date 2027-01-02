--TEST--
Modules: inline module constants survive an opcache cache hit
--SKIPIF--
<?php
if (!extension_loaded('Zend OPcache')) die('skip requires opcache');
?>
--FILE--
<?php
$php = getenv('TEST_PHP_EXECUTABLE');
$dir = __DIR__ . '/oc_const_tmp';
@mkdir($dir);
$cache = $dir . '/cache';
@mkdir($cache);

file_put_contents($dir . '/mod.inc', <<<'PHP'
<?php
module Vendor\App {
    public const VERSION = "1.2.3";
}
PHP);
file_put_contents($dir . '/consumer.php', <<<'PHP'
<?php
require __DIR__ . '/mod.inc';
echo Vendor\App\VERSION, "\n";
PHP);

$opts = '-d opcache.enable_cli=1 -d opcache.file_cache=' . escapeshellarg($cache)
      . ' -d opcache.file_cache_only=1 -d opcache.validate_timestamps=0'
      . ' -d opcache.file_update_protection=0';
$cmd = escapeshellarg($php) . ' -n ' . $opts . ' ' . escapeshellarg($dir . '/consumer.php') . ' 2>&1';
echo "run1: ", trim(shell_exec($cmd)), "\n";
// Run 2 must be served from the file cache: replace every source, so a recompile prints "recompiled".
$sources = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $src) {
    if (str_contains($src->getPathname(), '/cache/') || !preg_match('/\.(php|inc)$/', $src->getFilename())) continue;
    $sources[$src->getPathname()] = file_get_contents($src->getPathname());
    file_put_contents($src->getPathname(), "<?php echo 'recompiled ', basename(__FILE__), \"\\n\";");
}
echo "run2: ", trim(shell_exec($cmd)), "\n";
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) {
        if ($f === '.' || $f === '..') continue;
        rrmdir($d . '/' . $f);
    }
    @rmdir($d);
}
rrmdir(__DIR__ . '/oc_const_tmp');
?>
--EXPECT--
run1: 1.2.3
run2: 1.2.3
