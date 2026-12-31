--TEST--
Modules: a membership declaration ("module X;") must be the first statement in the file
--DESCRIPTION--
A `module X;` membership declaration owns the rest of the file, so it must come first (only a
leading declare() may precede it). Decision C: a membership file is MODULE-FIRST — the directive
establishes the file's base namespace, so a `namespace` BEFORE it is rejected while a relative
`namespace N;` AFTER it is the intended form. Definition blocks, code, or a namespace preceding
the directive are all rejected; `module X; namespace N;` and `module X; module Inner { … }` are
valid.
--SKIPIF--
<?php if (!function_exists('shell_exec')) die('skip shell_exec disabled'); ?>
--FILE--
<?php
function compiles(string $code): bool {
    $f = tempnam(sys_get_temp_dir(), 'memfirst') . '.php';
    file_put_contents($f, "<?php\n" . $code);
    /* Lint only: running a member file needs its module's definition */
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    return str_contains($out, 'No syntax errors detected');
}

echo "-- rejected: membership may not follow a block / code / namespace; a member namespace needs module:: --\n";
var_dump(compiles('module M { W; } module M; class W {}'));
var_dump(compiles('module M { W; } module N; class Q {}'));
var_dump(compiles('echo "x"; module M; class Y {}'));
var_dump(compiles('namespace A {} module M; class Z {}'));
var_dump(compiles('namespace A; module M; class Y {}'));
var_dump(compiles('module M; namespace A; class Y {}'));

echo "-- allowed: membership first, then a module:: namespace / nested block --\n";
var_dump(compiles('module M; class Y {}'));
var_dump(compiles('declare(strict_types=1); module M; class Y {}'));
var_dump(compiles('module M; namespace module::A; class Y {}'));
var_dump(compiles('module M; module Inner { class G {} }'));
?>
--EXPECT--
-- rejected: membership may not follow a block / code / namespace; a member namespace needs module:: --
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
bool(false)
-- allowed: membership first, then a module:: namespace / nested block --
bool(true)
bool(true)
bool(true)
bool(true)
