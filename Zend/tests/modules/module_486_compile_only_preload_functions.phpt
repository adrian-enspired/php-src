--TEST--
Modules: opcache_compile_file() preloads module functions and member names, as require does
--DESCRIPTION--
Module members are declared by their module's op, which a compile-only preload never runs:
preloading runs the declarations (not the file's code). Inline modules, namespace blocks and member
files; a member file whose module can't be loaded yet warns and stays undeclared.
--SKIPIF--
<?php
if (!extension_loaded('Zend OPcache')) die('skip requires opcache');
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
$php = getenv('TEST_PHP_EXECUTABLE');
$dir = __DIR__ . '/m486_tmp';
@mkdir($dir);
file_put_contents("$dir/inline.php", <<<'PHP'
<?php
module I {
    public function f() { return 'f'; }
    public function Sub\g as h;
    public class C {}
    public const K = 'K';
    namespace module::Sub { function g() { return 'g'; } }
}
PHP);
file_put_contents("$dir/def.php", "<?php\nmodule F { public function f; public function Sub\\g as h; public C; }\n");
file_put_contents("$dir/mem.php", "<?php\nmodule F;\nfunction f() { return 'mf'; }\nclass C {}\n");
file_put_contents("$dir/sub.php", "<?php\nmodule F;\nnamespace module::Sub;\nfunction g() { return 'mg'; }\n");
file_put_contents("$dir/orphan.php", "<?php\nmodule Nowhere;\nfunction f() {}\n");
file_put_contents("$dir/main.php", <<<'PHP'
<?php
echo I\f(), I\h(), I\Sub\g(), I\K, ' ', get_class(new I\C), "\n";
echo F\f(), F\h(), F\Sub\g(), ' ', get_class(new F\C), "\n";
echo function_exists('Nowhere\f') ? 'orphan declared' : 'orphan not declared', "\n";
require __DIR__ . '/inline.php';
require __DIR__ . '/mem.php';
echo "required again\n";
PHP);
$files = ['inline', 'def', 'mem', 'sub', 'orphan'];
foreach (['opcache_compile_file', 'require'] as $how) {
    $pre = "<?php\n";
    foreach ($files as $f) {
        $pre .= $how === 'require' && $f === 'orphan' ? '' : "$how(__DIR__ . '/$f.php');\n";
    }
    file_put_contents("$dir/preload.php", $pre);
    echo "-- $how\n";
    $out = shell_exec("$php -n -d opcache.enable_cli=1 -d opcache.preload=" . escapeshellarg("$dir/preload.php")
        . ' ' . escapeshellarg("$dir/main.php") . ' 2>&1');
    /* run-tests --preload drops "Warning: Can't preload" lines */
    echo str_replace([$dir, "Warning: Can't"], ['DIR', 'Warning: Cannot'], $out);
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m486_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
-- opcache_compile_file

Warning: Cannot preload module members of DIR/orphan.php: Module "Nowhere" not found in DIR/preload.php on line 6
fggK I\C
mfmgmg F\C
orphan not declared
required again
-- require
fggK I\C
mfmgmg F\C
orphan not declared
required again