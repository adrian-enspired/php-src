--TEST--
Modules: recording a claim forgets the visibility answers remembered for the request
--DESCRIPTION--
A member file's classes and functions are declared when it compiles, before its directive loads
the module's definition. One used in that window (here, by the autoloader loading the definition)
fails closed, and that answer is remembered for the request. Loading the definition records its
claims, which must replace it. A constant is declared only when the file runs, after the directive.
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
class: Cannot access internal module member "Lt\C" from outside its module
function: Cannot call internal module function Lt\f() from outside its module
constant: Undefined constant "Lt\K"
class: c
function: f
constant: k
