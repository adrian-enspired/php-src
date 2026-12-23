--TEST--
Modules: a member file's members don't exist while its directive loads the module
--DESCRIPTION--
A member file's classes, functions and constants are declared once its directive has loaded the
module's definition. Used in that window (here, by the autoloader loading the definition), they
don't exist yet; nothing is remembered from it, and once loaded they work.
--FILE--
<?php
$dir = __DIR__ . '/mod361_tmp';
@mkdir($dir);
file_put_contents($dir . '/def.php', "<?php\nmodule Lt { public C; public function f; public const K; }\n");
file_put_contents($dir . '/member.php', <<<'PHP'
<?php
module Lt;
class C { public function t() { return "c"; } }
function f() { return "f"; }
const K = "k";
PHP);

$c = "Lt\\C";
$f = "Lt\\f";
$try = function () use ($c, $f) {
    foreach ([
        'class' => fn() => (new $c)->t(),
        'function' => fn() => $f(),
        'constant' => fn() => constant('Lt\K'),
    ] as $kind => $use) {
        try { $r = $use(); }
        catch (\Error $e) { $r = $e->getMessage(); }
        echo "$kind: $r\n";
    }
};
spl_autoload_register(function ($n) use ($dir, $try) {
    if ($n === 'Lt') {
        $try();
        require $dir . '/def.php';
    }
});
require $dir . '/member.php';
$try();
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod361_tmp';
@unlink($dir . '/def.php');
@unlink($dir . '/member.php');
@rmdir($dir);
?>
--EXPECT--
class: Class "Lt\C" not found
function: Call to undefined function Lt\f()
constant: Undefined constant "Lt\K"
class: c
function: f
constant: k
