--TEST--
Modules: a COLD root member (no sub-namespace) is reachable by its namespaced name; canonical == member name
--DESCRIPTION--
A member declared directly in the module's namespace (Acme\Lib\Helper) has the same name and
member name. Reached cold by that name, its membership declaration loads the module's definition,
so it resolves public, and there is no separate member name to alias.
--FILE--
<?php
$dir = __DIR__ . '/mod103';
@mkdir($dir);

file_put_contents("$dir/manifest.php", <<<'PHP'
<?php
module Acme\Lib {
    public Helper;   // canonical == member name: Acme\Lib\Helper
}
PHP);

file_put_contents("$dir/helper.php", <<<'PHP'
<?php
module Acme\Lib;
class Helper {
    public function tag(): string { return "help"; }
}
PHP);

spl_autoload_register(function (string $name) use ($dir): void {
    if ($name === 'Acme\\Lib\\Helper') { require "$dir/helper.php";   return; }
    if ($name === 'Acme\\Lib')         { require "$dir/manifest.php"; return; }
});

$h = new Acme\Lib\Helper();
echo $h->tag(), "\n";
echo $h::class, "\n";
var_dump(class_exists('Acme\Lib\Helper'));
var_dump($h instanceof Acme\Lib\Helper);
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod103';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
help
Acme\Lib\Helper
bool(true)
bool(true)
