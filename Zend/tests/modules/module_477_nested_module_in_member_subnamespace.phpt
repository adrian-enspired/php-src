--TEST--
Modules: a nested module defined in a member file's sub-namespace is named in it
--DESCRIPTION--
`module O; namespace A; module I {}` defines O\A\I, nested in O: the parent's claim on A\I binds,
its member files name it in full, and it reaches O's internals as any module nested in O does.
--FILE--
<?php
$dir = __DIR__ . '/m477_tmp';
@mkdir($dir);
file_put_contents("$dir/o.php", "<?php\nmodule O { public module A\\I; internal module A\\H; internal class Secret {} }\n");
file_put_contents("$dir/i.php", <<<'PHP'
<?php
module O;
namespace A;
module I { public class C { function f() { return [new \O\A\H\D, new \O\Secret]; } } internal class Hid {} }
module H { public class D {} }
PHP);
file_put_contents("$dir/im.php", "<?php\nmodule O\\A\\I;\nclass E {}\n");
spl_autoload_register(function ($c) use ($dir) { if ($c === 'O') require "$dir/o.php"; });
require "$dir/i.php";
require "$dir/im.php";

$c = new O\A\I\C;
echo implode(' ', array_map('get_class', $c->f())), "\n";
$r = new ReflectionModule('O\A\I');
echo $r->getName(), ' in ', $r->getParentModule()?->getName(), "\n";
var_dump(class_exists('O\I\C', false));
foreach (['O\A\H\D', 'O\A\I\Hid', 'O\A\I\E'] as $n) {
    try { new $n; echo "$n ok\n"; } catch (Error $e) { echo $e->getMessage(), "\n"; }
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m477_tmp';
foreach (['o', 'i', 'im'] as $f) @unlink("$dir/$f.php");
@rmdir($dir);
?>
--EXPECT--
O\A\H\D O\Secret
O\A\I in O
bool(false)
Cannot access "O\A\H\D": module "O\A\H" is internal to its parent module
Cannot access internal module member "O\A\I\Hid" from outside its module
Cannot access internal module member "O\A\I\E" from outside its module
