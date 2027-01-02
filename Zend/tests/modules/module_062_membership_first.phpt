--TEST--
Modules: a membership declaration ("module X;") must be the first statement in the file
--DESCRIPTION--
A `module X;` membership declaration owns the rest of the file, so it must come first (only a
leading declare() may precede it). It sets the file's namespace: a namespace before it is rejected,
and one after it must lie in the module (`namespace module::N;`); `namespace N;` is rejected.
Definition blocks or code before the declaration are rejected; `module X; namespace module::N;` and
`module X; module Inner { … }` are valid.
--SKIPIF--
<?php if (!function_exists('shell_exec')) die('skip shell_exec disabled'); ?>
--FILE--
<?php
function compiles(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'memfirst'); @unlink($f); $f .= '.php';
    file_put_contents($f, "<?php\n" . $code);
    /* Lint only: running a member file needs its module's definition */
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    if (str_contains($out, 'No syntax errors detected')) return 'ok';
    return preg_match('/(?:Fatal|Parse) error: (.*?) in \//', $out, $m) ? $m[1] : trim($out);
}

echo "-- rejected: membership may not follow a block / code / namespace; a member namespace needs module:: --\n";
echo compiles('module M { W; } module M; class W {}'), "\n";
echo compiles('module M { W; } module N; class Q {}'), "\n";
echo compiles('echo "x"; module M; class Y {}'), "\n";
echo compiles('namespace A {} module M; class Z {}'), "\n";
echo compiles('namespace A; module M; class Y {}'), "\n";
echo compiles('module M; namespace A; class Y {}'), "\n";

echo "-- allowed: membership first, then a module:: namespace / nested block --\n";
echo compiles('module M; class Y {}'), "\n";
echo compiles('declare(strict_types=1); module M; class Y {}'), "\n";
echo compiles('module M; namespace module::A; class Y {}'), "\n";
echo compiles('module M; module Inner { class G {} }'), "\n";
?>
--EXPECT--
-- rejected: membership may not follow a block / code / namespace; a member namespace needs module:: --
A module membership declaration ("module M;") must be the first statement in the file
A module membership declaration ("module N;") must be the first statement in the file
A module membership declaration ("module M;") must be the first statement in the file
A module membership declaration ("module M;") must be the first statement in the file
A module membership declaration ("module M;") must be the file's first statement; its namespace is derived from the module, and any `namespace` must follow it, not precede it
Namespace A is not contained in module M
-- allowed: membership first, then a module:: namespace / nested block --
ok
ok
ok
ok
