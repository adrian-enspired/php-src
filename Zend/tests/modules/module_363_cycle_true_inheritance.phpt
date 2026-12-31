--TEST--
Modules: a true inheritance cycle across modules fails like the namespace equivalent
--DESCRIPTION--
P\C (inline in P's definition) extends Q\X, whose member file extends P\C back; and the same with
claims only (member files G\Y and H\X extend each other). The inner autoload of a class already
being autoloaded misses, so this is "Class not found" thrown from the inner file -- the same
error as the equivalent namespace classes R\C / S\X. No recursion, no assertion; the claims of
both modules stay registered.

Skipped under opcache: there, an autoloaded inheritance cycle (with or without modules) is linked
instead of failing (pre-existing; `instanceof` on the result then overflows the stack).
--SKIPIF--
<?php
if (function_exists('opcache_get_status') && is_array(@opcache_get_status(false)))
    die('skip opcache links an autoloaded inheritance cycle instead of failing (pre-existing, not module-specific)');
?>
--FILE--
<?php
$files = [
    'P.php' => '<?php module P { public class C extends \\Q\\X {} }',
    'Q.php' => '<?php module Q { public X; }',
    'Q/X.php' => '<?php module Q; class X extends \\P\\C {}',
    'G.php' => '<?php module G { public Y; }',
    'G/Y.php' => '<?php module G; class Y extends \\H\\X {}',
    'H.php' => '<?php module H { public X; }',
    'H/X.php' => '<?php module H; class X extends \\G\\Y {}',
    'R/C.php' => '<?php namespace R; class C extends \\S\\X {}',
    'S/X.php' => '<?php namespace S; class X extends \\R\\C {}',
];
$dir = __DIR__ . '/module363_tmp';
foreach ($files as $f => $src) {
    @mkdir(dirname("$dir/$f"), 0777, true);
    file_put_contents("$dir/$f", $src);
}
$seen = [];
spl_autoload_register(function (string $n) use ($dir, &$seen) {
    $f = "$dir/" . str_replace('\\', '/', $n) . '.php';
    $seen[] = $n . (is_file($f) ? '' : '(miss)');
    if (is_file($f)) require $f;
});
function attempt(string $label, callable $fn): void {
    global $seen;
    $seen = [];
    try { $r = $fn(); }
    catch (Throwable $e) { $r = get_class($e) . ": " . $e->getMessage() . " (" . basename($e->getFile()) . ")"; }
    echo $label, ": ", $r, "\n";
    echo "  loads: ", implode(' > ', $seen), "\n";
}

attempt('P\C (inline)', fn() => get_class(new P\C));
attempt('G\Y (member files)', fn() => get_class(new G\Y));
attempt('R\C (namespaces)', fn() => get_class(new R\C));
foreach (['P\C', 'Q\X', 'G\Y', 'H\X', 'R\C', 'S\X'] as $c) echo $c, class_exists($c, false) ? " declared" : " absent", "\n";
foreach (['P' => 'C', 'Q' => 'X', 'G' => 'Y', 'H' => 'X'] as $m => $s) echo "$m\\$s is ", (new ReflectionModule($m))->getSymbolVisibility($s), "\n";
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/module363_tmp');
?>
--EXPECT--
P\C (inline): Error: Class "P\C" not found (X.php)
  loads: P\C(miss) > P > Q\X > Q
G\Y (member files): Error: Class "G\Y" not found (X.php)
  loads: G\Y > G > H\X > H
R\C (namespaces): Error: Class "R\C" not found (X.php)
  loads: R\C > S\X
P\C absent
Q\X absent
G\Y absent
H\X absent
R\C absent
S\X absent
P\C is public
Q\X is public
G\Y is public
H\X is public
