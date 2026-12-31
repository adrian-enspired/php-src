--TEST--
Modules: attributed module constants (member file and inline) keep their own attributes
--DESCRIPTION--
A file's constants share one attributes table, each constant's told apart by its offset.
Each constant, and its member name from an `as` claim, reports its own attributes (#[Deprecated]
included), with or without opcache, and when preloaded. So does an inline module constant, which is
a constant (not a class constant) of its module.
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
$dir = __DIR__ . '/m475_tmp';
@mkdir($dir);
file_put_contents("$dir/def.php", <<<'PHP'
<?php
module M { public const A; public const Sub\B as BB; }

module N {
    #[\Attr('n')] public const X = 3;
    #[\Deprecated('use X')] public const Y = 4;
    #[\DelayedTargetValidation] #[\Override] public const Z = 5;
}
PHP);
file_put_contents("$dir/mem.php", <<<'PHP'
<?php
module M;
#[Attr('a')]
const A = 1;
PHP);
file_put_contents("$dir/sub.php", <<<'PHP'
<?php
module M;
namespace module::Sub;
#[\Deprecated('use A')]
const B = 2;
PHP);
$attr = "if (!class_exists('Attr', false)) { eval('#[\\\\Attribute] class Attr { function __construct(public string \$v) {} }'); }\n"
    . "if (!class_exists('M\\\\Attr', false)) { eval('namespace M; #[\\\\Attribute] class Attr { function __construct(public string \$v) {} }'); }\n";
file_put_contents("$dir/preload.php", "<?php\n$attr" . "require __DIR__ . '/def.php';\nrequire __DIR__ . '/mem.php';\nrequire __DIR__ . '/sub.php';\n");
file_put_contents("$dir/run.php", "<?php\n$attr" . <<<'PHP'
if (!defined('M\A')) {
    require __DIR__ . '/def.php';
    require __DIR__ . '/mem.php';
    require __DIR__ . '/sub.php';
}
foreach (['M\A', 'M\Sub\B', 'M\BB', 'N\X', 'N\Y', 'N\Z'] as $n) {
    $r = new ReflectionConstant($n);
    echo $n, ': ', implode(',', array_map(fn($a) => $a->getName() . '(' . implode(',', $a->getArguments()) . ')',
        $r->getAttributes())), $r->isDeprecated() ? ' deprecated' : '', "\n";
}
echo @M\Sub\B, M\A, @N\Y, "\n";
try { (new ReflectionConstant('N\Z'))->getAttributes()[1]->newInstance(); } catch (Error $e) { echo $e->getMessage(), "\n"; }
PHP);
$php = escapeshellarg(PHP_BINARY) . ' -n';
$run = ' ' . escapeshellarg("$dir/run.php") . ' 2>&1';
$oc = ' -d opcache.enable_cli=1';
foreach ([
    'vm' => $php . $run,
    'opcache' => extension_loaded('Zend OPcache') ? $php . $oc . $run : null,
    'preload' => extension_loaded('Zend OPcache')
        ? $php . $oc . ' -d opcache.preload=' . escapeshellarg("$dir/preload.php") . $run : null,
] as $mode => $cmd) {
    $out = $cmd === null ? "(skipped)\n" : shell_exec($cmd);
    echo "== $mode\n", $out === "(skipped)\n" ? '' : $out;
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m475_tmp';
foreach (['def', 'mem', 'sub', 'preload', 'run'] as $f) { @unlink("$dir/$f.php"); }
@rmdir($dir);
?>
--EXPECT--
== vm
M\A: M\Attr(a)
M\Sub\B: Deprecated(use A) deprecated
M\BB: Deprecated(use A) deprecated
N\X: Attr(n)
N\Y: Deprecated(use X) deprecated
N\Z: DelayedTargetValidation(),Override()
214
Attribute "Override" cannot target constant (allowed targets: method, property, class constant)
== opcache
M\A: M\Attr(a)
M\Sub\B: Deprecated(use A) deprecated
M\BB: Deprecated(use A) deprecated
N\X: Attr(n)
N\Y: Deprecated(use X) deprecated
N\Z: DelayedTargetValidation(),Override()
214
Attribute "Override" cannot target constant (allowed targets: method, property, class constant)
== preload
M\A: M\Attr(a)
M\Sub\B: Deprecated(use A) deprecated
M\BB: Deprecated(use A) deprecated
N\X: Attr(n)
N\Y: Deprecated(use X) deprecated
N\Z: DelayedTargetValidation(),Override()
214
Attribute "Override" cannot target constant (allowed targets: method, property, class constant)
