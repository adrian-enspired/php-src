--TEST--
Modules: definitions that load each other re-entrantly, with an acyclic class graph
--DESCRIPTION--
Module loading may be cyclic while the classes are not. M's definition has an inline member
extending N\X; autoloading N\X runs `module N;`, which loads N's definition, whose inline member
extends M\Y; M\Y's member file then runs `module M;` while M's definition is still executing. M's
backing class was bound when its definition compiled, so the directive does not load M again,
and M's claims (registered when the definition compiled) are in place: M\Y is public to N.

With claims only in the definitions (no inline members), a definition never autoloads anything,
so mutual references between member files -- in method bodies, or in extends/implements of an
acyclic graph -- behave as they do between namespaces.
--FILE--
<?php
$files = [
    'M.php' => '<?php module M { public Y; public class C extends \\N\\X {} }',
    'M/Y.php' => '<?php module M; class Y {}',
    'N.php' => '<?php module N { public X; public class Z extends \\M\\Y {} }',
    'N/X.php' => '<?php module N; class X {}',
    'A.php' => '<?php module A { public Y; internal H; }',
    'A/Y.php' => '<?php module A; class Y { public function peer(): string { return get_class(new \\B\\X) . "/" . (new H)->t(); } }',
    'A/H.php' => '<?php module A; class H { public function t(): string { return "h"; } }',
    'B.php' => '<?php module B { public X; }',
    'B/X.php' => '<?php module B; class X { public function peer(): string { return get_class(new \\A\\Y); } }',
    'E.php' => '<?php module E { public Y; public I; }',
    'E/I.php' => '<?php module E; interface I {}',
    'E/Y.php' => '<?php module E; class Y extends \\F\\X implements I {}',
    'F.php' => '<?php module F { public X; public J; }',
    'F/J.php' => '<?php module F; interface J {}',
    'F/X.php' => '<?php module F; class X implements \\E\\I, J {}',
];
$dir = __DIR__ . '/module362_tmp';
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

attempt('M\C', fn() => implode(' < ', [get_class($c = new M\C), ...array_values(class_parents($c))]));
attempt('N\Z', fn() => get_parent_class(new N\Z));
echo "M\\Y is ", (new ReflectionModule('M'))->getSymbolVisibility('Y'), "\n";

attempt('A\Y bodies', fn() => (new A\Y)->peer() . ' ' . (new B\X)->peer());
attempt('E\Y extends/implements', fn() => implode(',', class_implements(new E\Y)));
?>
--CLEAN--
<?php
function rrmdir(string $d): void {
    if (!file_exists($d)) return;
    if (!is_dir($d)) { @unlink($d); return; }
    foreach (scandir($d) as $f) { if ($f !== '.' && $f !== '..') rrmdir("$d/$f"); }
    @rmdir($d);
}
rrmdir(__DIR__ . '/module362_tmp');
?>
--EXPECT--
M\C: M\C < N\X
  loads: M\C(miss) > M > N\X > N
N\Z: M\Y
  loads: M\Y
M\Y is public
A\Y bodies: B\X/h A\Y
  loads: A\Y > A > B\X > B > A\H
E\Y extends/implements: E\I,F\J
  loads: E\Y > E > F\X > F > E\I > F\J
