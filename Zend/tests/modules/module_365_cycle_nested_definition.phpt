--TEST--
Modules: a nested module's definition and its parent's definition loading each other
--DESCRIPTION--
N claims its nested module Inner (defined in a member file of N) and has an inline member
extending Inner's inline member, which extends a member file class of N. Loading N's definition
loads Inner's, whose `module N;` finds N mid-load (already bound) and does not reload it: works.

O claims Inner too, but its inline member extends Inner's member-file class O\Inner\B. Reaching
O\Inner\B first: `module O\Inner;` loads Inner's definition, whose `module O;` loads O's. O's
inline member is declared on its first lookup, not then, so nothing needs O\Inner\B while it is
being autoloaded: it loads, and O\A, looked up later, extends it. Like the namespace equivalent.
--FILE--
<?php
$files = [
    'N.php' => '<?php module N { public Inner; public P; public class A extends Inner\\D {} }',
    'N/P.php' => '<?php module N; class P {}',
    'N/Inner.php' => '<?php
module N;
module Inner { public B; public class D extends \\N\\P {} }',
    'N/Inner/B.php' => '<?php module N\\Inner; class B implements \\Countable { public function count(): int { return 1; } }',
    'O.php' => '<?php module O { public Inner; public class A extends Inner\\B {} }',
    'O/Inner.php' => '<?php
module O;
module Inner { public B; }',
    'O/Inner/B.php' => '<?php module O\\Inner; class B implements \\Countable { public function count(): int { return 1; } }',
];
$dir = __DIR__ . '/module365_tmp';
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

attempt('N\A', fn() => implode(' < ', [get_class($a = new N\A), ...array_values(class_parents($a))]));
attempt('N\Inner\B', fn() => count(new N\Inner\B));
echo "N\\Inner is ", (new ReflectionModule('N'))->getSymbolVisibility('Inner'), " in ", (new ReflectionModule('N\Inner'))->getParentModule()->getName(), "\n";

attempt('O\Inner\B', fn() => count(new O\Inner\B));
attempt('O\Inner\B again', fn() => count(new O\Inner\B));
attempt('O\A', fn() => get_class(new O\A));
echo "O\\Inner is ", (new ReflectionModule('O'))->getSymbolVisibility('Inner'), "\n";
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/module365_tmp');
?>
--EXPECT--
N\A: N\A < N\Inner\D < N\P
  loads: N\A(miss) > N > N\Inner\D(miss) > N\Inner > N\P
N\Inner\B: 1
  loads: N\Inner\B
N\Inner is public in N
O\Inner\B: 1
  loads: O\Inner\B > O\Inner > O
O\Inner\B again: 1
  loads: 
O\A: O\A
  loads: 
O\Inner is public
