--TEST--
Modules: a nested-module claim ("public Inner;") + split definition; chained membership blocked
--FILE--
<?php
$dir = __DIR__ . '/nmc_tmp';
@mkdir($dir);

file_put_contents("$dir/def.php", <<<'PHP'
<?php
module Outer {
    public class Widget {}
    public Pub;
    internal Priv;
}
PHP);
file_put_contents("$dir/pub.php", <<<'PHP'
<?php
module Outer;
module Pub { public class Gadget { public function w(): string { return "gadget"; } } }
PHP);
file_put_contents("$dir/priv.php", <<<'PHP'
<?php
module Outer;
module Priv {
    public class Secret { public function s(): string { return "secret"; } }
}
PHP);

require "$dir/def.php";
require "$dir/pub.php";
require "$dir/priv.php";

$r = new ReflectionModule("Outer");
echo "modules: ", implode(",", $r->getModuleNames()), "\n";
echo "vis Pub:  ", $r->getSymbolVisibility("Outer\Pub"), "\n";
echo "vis Priv: ", $r->getSymbolVisibility("Outer\Priv"), "\n";

echo "pub: ", (new Outer\Pub\Gadget)->w(), "\n";

try { new Outer\Priv\Secret(); echo "LEAKED\n"; }
catch (\Error $e) { echo "priv outside: denied: ", $e->getMessage(), "\n"; }

$out = shell_exec(getenv('TEST_PHP_EXECUTABLE') . ' -n -r ' . escapeshellarg('module A; module B; class C {}') . ' 2>&1');
echo "chained: ", (strpos($out, 'already declares') !== false ? 'blocked' : trim($out)), "\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/nmc_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
modules: Outer\Pub,Outer\Priv
vis Pub:  public
vis Priv: internal
pub: gadget
priv outside: denied: Cannot access "Outer\Priv\Secret": module "Outer\Priv" is internal to its parent module
chained: blocked
