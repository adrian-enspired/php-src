--TEST--
Modules: member-file naming, namespace-relative references, use aliases, membership first
--DESCRIPTION--
`module X\Y\Z;` sets the file's namespace; a member under `namespace module::Sub;` is named
X\Y\Z\Sub\Name. References inside a member file resolve relative to its namespace, `use` aliases
resolve to what they import, and the membership declaration must come first.
--SKIPIF--
<?php if (!function_exists('shell_exec')) die('skip shell_exec required'); ?>
--FILE--
<?php
$dir = __DIR__ . '/mod097';
@mkdir($dir);

file_put_contents("$dir/manifest.php", <<<'PHP'
<?php
module X\Y\Z {
    public C;
    public D;
    public U;
}
PHP);
file_put_contents("$dir/C.php", <<<'PHP'
<?php
module X\Y\Z;
class C {
    public function tag(): string { return "C"; }
    public function makeD(): object { return new D(); }   // bare ref -> X\Y\Z\D
}
PHP);
file_put_contents("$dir/D.php", "<?php\nmodule X\\Y\\Z;\nclass D { public function tag(): string { return 'D'; } }\n");
file_put_contents("$dir/Ext.php", "<?php\nnamespace Ext;\nclass Thing { public function who(): string { return 'ext'; } }\n");
file_put_contents("$dir/U.php", <<<'PHP'
<?php
module X\Y\Z;
use Ext\Thing as T;
class U {
    public function make(): object { return new T(); }    // use-alias -> Ext\Thing
}
PHP);
file_put_contents("$dir/K.php", "<?php\nmodule X\\Y\\Z;\nnamespace module::N;\nclass K {}\n");

require "$dir/manifest.php";
require "$dir/Ext.php";
require "$dir/D.php";
require "$dir/C.php";
require "$dir/U.php";
require "$dir/K.php";

echo "-- root member naming + sibling reference --\n";
var_dump(class_exists('X\Y\Z\C'));
echo (new X\Y\Z\C)->tag(), "\n";
echo (new X\Y\Z\C)::class, "\n";
echo (new X\Y\Z\C)->makeD()->tag(), "\n";

echo "-- use alias resolves to the imported FQN --\n";
echo (new X\Y\Z\U)->make()->who(), "\n";
echo (new X\Y\Z\U)->make()::class, "\n";

echo "-- namespaced member: name carries the sub-namespace, gated internal in C1 --\n";
var_dump(class_exists('X\Y\Z\N\K'));
try { new \X\Y\Z\N\K(); echo "NOT GATED\n"; }
catch (\Error $e) { echo str_contains($e->getMessage(), 'internal module member') ? "gated\n" : "$e\n"; }

echo "-- membership file must be module-first --\n";
$f = tempnam(sys_get_temp_dir(), 'mf'); @unlink($f); $f .= '.php';
file_put_contents($f, "<?php\nnamespace A\\B;\nmodule X\\Y\\Z;\nclass C {}\n");
$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
@unlink($f);
echo (stripos($out, 'must be the file') !== false) ? "rejected\n" : "NOT REJECTED: $out\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod097';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
-- root member naming + sibling reference --
bool(true)
C
X\Y\Z\C
D
-- use alias resolves to the imported FQN --
ext
Ext\Thing
-- namespaced member: name carries the sub-namespace, gated internal in C1 --
bool(true)
gated
-- membership file must be module-first --
rejected
