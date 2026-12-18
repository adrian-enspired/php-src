--TEST--
Modules: inline module constants that refer to each other across modules
--DESCRIPTION--
M\K and N\K (inline constants) refer to each other. Reading M\K loads M, then N, and the cycle is
detected like the class-constant equivalent (P\A::K / P\B::K): "Cannot declare self-referencing
constant", naming the constant as written ("M\K"), not by its storage on the module's backing
class ("M::\K").

The throw happens while FETCH_CONSTANT materializes the module constant; the fetch's result must
still be initialized (UNDEF) for exception handling, which frees it.
--FILE--
<?php
$files = [
    'M.php' => '<?php module M { public const K = \\N\\K . "m"; }',
    'N.php' => '<?php module N { public const K = \\M\\K . "n"; }',
    'P/A.php' => '<?php namespace P; class A { const K = B::K . "a"; }',
    'P/B.php' => '<?php namespace P; class B { const K = A::K . "b"; }',
];
$dir = __DIR__ . '/module369_tmp';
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

attempt('M\K', fn() => \M\K);
attempt('M\K again', fn() => \M\K);
attempt('P\A::K', fn() => \P\A::K);
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/module369_tmp');
?>
--EXPECT--
M\K: Error: Cannot declare self-referencing constant M\K (N.php)
  loads: M > N
M\K again: Error: Cannot declare self-referencing constant M\K (N.php)
  loads: 
P\A::K: Error: Cannot declare self-referencing constant P\B::K (A.php)
  loads: P\A > P\B
