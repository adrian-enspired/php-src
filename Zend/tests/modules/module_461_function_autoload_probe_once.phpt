--TEST--
Modules: a missed namespaced function call autoloads its namespace once per request
--FILE--
<?php
$seen = [];
spl_autoload_register(function ($c) use (&$seen) { $seen[] = $c; });

for ($i = 0; $i < 3; $i++) {
    try { \Shop\Cart\f(); } catch (Error $e) { echo $e->getMessage(), "\n"; }
}
echo implode(', ', $seen), "\n";

$seen = [];
spl_autoload_register(function ($c) {
    if ($c === 'Shop\Cart') { eval('namespace Shop; module Cart { public function f() { return "f"; } }'); }
});
echo \Shop\Cart\f(), "\n";
echo implode(', ', $seen), "\n";
?>
--EXPECT--
Call to undefined function Shop\Cart\f()
Call to undefined function Shop\Cart\f()
Call to undefined function Shop\Cart\f()
Shop\Cart, Shop
f
Shop\Cart
