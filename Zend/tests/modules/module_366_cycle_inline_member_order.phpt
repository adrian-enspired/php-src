--TEST--
Modules: an inline member reached by the autoload-miss probe while its module's definition runs
--DESCRIPTION--
D (inline) extends Y (member file), which extends C (inline in the same definition). Inline
members are declared on their first lookup, not in block order: reaching D loads M's definition,
declaring D autoloads M\Y, and declaring Y looks up M\C, which is then declared. Unlike two
classes in one namespace file, the order in the block doesn't matter (S declares C before D).
--FILE--
<?php
$files = [
    'M.php' => '<?php module M { public Y; public class D extends Y {} public class C implements \\Countable { public function count(): int { return 3; } } }',
    'M/Y.php' => '<?php module M; class Y extends C {}',
    'S.php' => '<?php module S { public Y; public class C implements \\Countable { public function count(): int { return 3; } } public class D extends Y {} }',
    'S/Y.php' => '<?php module S; class Y extends C {}',
];
$dir = __DIR__ . '/module366_tmp';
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

attempt('M\D', fn() => count(new M\D));
attempt('M\C', fn() => count(new M\C));
attempt('M\D again', fn() => count(new M\D));
attempt('S\D', fn() => count(new S\D) . ' ' . count(new S\C));
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/module366_tmp');
?>
--EXPECT--
M\D: 3
  loads: M\D(miss) > M > M\Y
M\C: 3
  loads: 
M\D again: 3
  loads: 
S\D: 3 3
  loads: S\D(miss) > S > S\Y
