--TEST--
Modules: a preloaded module keeps its claims for members loaded at runtime, and for reflection
--SKIPIF--
<?php
if (!extension_loaded('Zend OPcache')) die('skip requires opcache');
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
$php = getenv('TEST_PHP_EXECUTABLE');
$dir = __DIR__ . '/m345_tmp';
@mkdir($dir);
file_put_contents("$dir/def.php", "<?php\nmodule PM { public Thing; internal Hidden; public Sub\\Deep; class Here {} }\n");
file_put_contents("$dir/thing.php", "<?php\nmodule PM;\nclass Thing {}\nclass Hidden {}\n");
file_put_contents("$dir/deep.php", "<?php\nmodule PM;\nnamespace Sub;\nclass Deep {}\n");
file_put_contents("$dir/main.php", <<<'PHP'
<?php
$r = new ReflectionModule('PM');
foreach (['Thing', 'Hidden', 'Deep', 'Here'] as $n) {
    echo $n, ': ', $r->getSymbolVisibility($n), ' loaded=', var_export($r->isMemberLoaded($n), true), "\n";
}
require __DIR__ . '/thing.php';
require __DIR__ . '/deep.php';
foreach (['PM\Thing', 'PM\Hidden', 'PM\Deep'] as $c) {
    try { echo $c, ' => ', get_class(new $c), "\n"; }
    catch (Error $e) { echo $e->getMessage(), "\n"; }
}
PHP);
// compiled only, and executed
foreach (['opcache_compile_file(__DIR__ . "/def.php");', 'require __DIR__ . "/def.php";'] as $how) {
    file_put_contents("$dir/preload.php", "<?php\n$how\n");
    echo "-- $how\n";
    echo shell_exec("$php -n -d opcache.enable_cli=1 -d opcache.preload=" . escapeshellarg("$dir/preload.php")
        . ' ' . escapeshellarg("$dir/main.php") . ' 2>&1');
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m345_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
-- opcache_compile_file(__DIR__ . "/def.php");
Thing: public loaded=false
Hidden: internal loaded=false
Deep: public loaded=false
Here: public loaded=true
PM\Thing => PM\Thing
PM\Hidden => Cannot access internal module member "PM\Hidden" from outside its module
PM\Deep => PM\Sub\Deep
-- require __DIR__ . "/def.php";
Thing: public loaded=false
Hidden: internal loaded=false
Deep: public loaded=false
Here: public loaded=true
PM\Thing => PM\Thing
PM\Hidden => Cannot access internal module member "PM\Hidden" from outside its module
PM\Deep => PM\Sub\Deep
