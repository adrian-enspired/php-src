--TEST--
Modules: a member file whose definition's inline member depends on it (module-introduced load cycle)
--DESCRIPTION--
K claims Y (member file) and has an inline member `C extends Y`. Reaching K\Y first: its member
file's `module K;` runs before Y is declared and loads K's definition. K's inline members are
declared on their first lookup, not when the definition runs, so the definition can't need K\Y
while K\Y is being autoloaded: K\Y loads, and K\C, looked up later, extends it. As in the
namespace equivalent (L), the order doesn't matter: reaching K's inline member first (module J)
works too, and so does a Y that is bound when its file compiles (module M).
--FILE--
<?php
$files = [
    'M.php' => '<?php module M { public Y; public class C extends Y {} }',
    'M/Y.php' => '<?php module M; class Y {}',
    'K.php' => '<?php module K { public Y; public I; public class C extends Y {} }',
    'K/I.php' => '<?php module K; interface I {}',
    'K/Y.php' => '<?php module K; class Y implements I {}',
    'J.php' => '<?php module J { public Y; public I; public class C extends Y {} }',
    'J/I.php' => '<?php module J; interface I {}',
    'J/Y.php' => '<?php module J; class Y implements I {}',
    'L/C.php' => '<?php namespace L; class C extends Y {}',
    'L/I.php' => '<?php namespace L; interface I {}',
    'L/Y.php' => '<?php namespace L; class Y implements I {}',
];
$dir = __DIR__ . '/module364_tmp';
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

attempt('M\Y (bound at compile)', fn() => get_class(new M\Y) . ' ' . get_class(new M\C));
attempt('K\Y', fn() => get_class(new K\Y));
attempt('K\Y again', fn() => get_class(new K\Y));
attempt('K\C', fn() => get_class(new K\C));
echo "K loaded: ", class_exists('K\C', false) ? 'C' : 'no C', ", claims: ", implode(',', (new ReflectionModule('K'))->getMemberClasses()), "\n";
attempt('J\C first', fn() => get_class(new J\C) . ' ' . get_class(new J\Y));
attempt('L\Y (namespace)', fn() => get_class(new L\Y) . ' ' . get_class(new L\C));
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/module364_tmp');
?>
--EXPECT--
M\Y (bound at compile): M\Y M\C
  loads: M\Y > M
K\Y: K\Y
  loads: K\Y > K > K\I
K\Y again: K\Y
  loads: 
K\C: K\C
  loads: 
K loaded: C, claims: K\Y,K\I,K\C
J\C first: J\C J\Y
  loads: J\C(miss) > J > J\Y > J\I
L\Y (namespace): L\Y L\C
  loads: L\Y > L\I > L\C
