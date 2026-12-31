--TEST--
Modules: a class-like, a function and a constant may share a name, each with its own claim
--FILE--
<?php
namespace {
    $t = function ($l, $f) {
        try { $r = var_export($f(), true); echo "$l: $r\n"; }
        catch (Error $e) { echo "$l: ", $e->getMessage(), "\n"; }
    };
}

module In {
    class S {}
    internal function s() { return 'fs'; }
    const S = 1;
    internal const s = 2;
    function inside() { return [s(), S, \In\s]; }
}

namespace {
$t('inline class', fn() => get_class(new In\S));
$t('inline function', fn() => In\s());
$t('inline const S', fn() => In\S);
$t('inline const s', fn() => constant('In\s'));
$t('inline inside', fn() => In\inside());

$dir = __DIR__ . '/m116_tmp';
@mkdir($dir);
file_put_contents("$dir/def.php", <<<'PHP'
<?php
module Mf {
    public S;
    internal function s;
    public const S;
    public function Sub\g as h;
}
PHP);
file_put_contents("$dir/mem.php", <<<'PHP'
<?php
module Mf;
class S {}
function s() { return 'fs'; }
const S = 1;
PHP);
file_put_contents("$dir/sub.php", "<?php\nmodule Mf;\nnamespace module::Sub;\nfunction g() { return 'g'; }\n");
foreach (['def first' => ['def', 'mem', 'sub'], 'member file first (cold)' => ['mem', 'def']] as $order => $files) {
    echo "-- $order\n";
    if ($order !== 'def first') {
        /* The member file compiles before its definition loads; its directive autoloads it */
        file_put_contents("$dir/cold.php", "<?php\nspl_autoload_register(function (\$c) { if (\$c === 'Mf') require __DIR__ . '/def.php'; });\n"
            . "require __DIR__ . '/mem.php';\nrequire __DIR__ . '/sub.php';\n"
            . "try { Mf\\s(); } catch (Error \$e) { echo 'function: ', \$e->getMessage(), \"\\n\"; }\n"
            . "echo 'class: ', get_class(new Mf\\S), \"\\nconst: \", Mf\\S, \"\\n\";\n");
        echo shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg("$dir/cold.php") . ' 2>&1');
        continue;
    }
    foreach ($files as $f) require "$dir/$f.php";
    $t('class', fn() => get_class(new Mf\S));
    $t('function', fn() => Mf\s());
    $t('const', fn() => Mf\S);
    $t('function member name', fn() => Mf\h());
}

foreach ([
    'module D1 { public A; public function A; public const A; }',
    'module D2 { function f; function f; }',
    'module D3 { const K; const K; }',
    'module D4 { function a\x; function b\x; }',
    'module D5 { function &f; }',
    'module D6 { const a\\J; const b\\J; }',
    'module D7 { const Sub\\K as K2; }',
] as $code) {
    $f = "$dir/lint.php";
    file_put_contents($f, "<?php\n$code\n");
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
    echo $code, ': ', preg_match('/Fatal error: (.*) in \//', $out, $m) ? $m[1] : 'ok', "\n";
}
}
--CLEAN--
<?php
$dir = __DIR__ . '/m116_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
inline class: 'In\\S'
inline function: Cannot call internal module function In\s() from outside its module
inline const S: 1
inline const s: Cannot access internal module constant In\s from outside its module
inline inside: array (
  0 => 'fs',
  1 => 1,
  2 => 2,
)
-- def first
class: 'Mf\\S'
function: Cannot call internal module function Mf\s() from outside its module
const: 1
function member name: 'g'
-- member file first (cold)
function: Cannot call internal module function Mf\s() from outside its module
class: Mf\S
const: 1
module D1 { public A; public function A; public const A; }: ok
module D2 { function f; function f; }: Duplicate module member name "D2\f" in module "D2"; two members resolve to it - disambiguate one with `as`
module D3 { const K; const K; }: Duplicate module member name "D3\K" in module "D3"; two members resolve to it - disambiguate one with `as`
module D4 { function a\x; function b\x; }: Duplicate module member name "D4\x" in module "D4"; two members resolve to it - disambiguate one with `as`
module D5 { function &f; }: A function claim cannot be by-reference; place "&" on the function's definition
module D6 { const a\J; const b\J; }: ok
module D7 { const Sub\K as K2; }: ok
