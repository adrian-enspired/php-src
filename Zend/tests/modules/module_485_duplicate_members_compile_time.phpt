--TEST--
Modules: a file's repeated module member is a compile error (lint), across files a runtime error
--DESCRIPTION--
A module's members are unconditional, so a name a file declares twice is known at compile time:
in a module block (with its namespace blocks) or in one member file. Kinds don't clash. A repeat
in another file is found when that file loads, as for plain functions and classes.
--FILE--
<?php
function lint(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'm485'); @unlink($f); $f .= '.php';
    file_put_contents($f, "<?php\n" . $code . "\n");
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    $out = str_replace($f, 'FILE', $out);
    return preg_match('/Fatal error: (.*) in FILE on line/', $out, $m)
        ? $m[1] : (str_contains($out, 'No syntax errors') ? 'ok' : trim($out));
}
foreach ([
    'block'              => "module M {\n    function f() {}\n    function F() {}\n}",
    'block, ns blocks'   => "module M {\n    namespace module::A { function f() {} }\n    namespace M\\A { function f() {} }\n}",
    'block, own and ns'  => "module M {\n    function f() {}\n    namespace M { function f() {} }\n}",
    'member file'        => "module M;\nfunction f() {}\nfunction F() {}",
    'member file class'  => "module M;\nclass C {}\nclass c {}",
    'kinds do not clash' => "module M;\nfunction c() {}\nclass C {}\nconst C = 1;",
    'other namespace ok' => "module M {\n    function f() {}\n    namespace module::A { function f() {} }\n}",
] as $label => $code) {
    echo $label, ': ', lint($code), "\n";
}

$dir = __DIR__ . '/m485_tmp';
@mkdir($dir);
file_put_contents("$dir/a.php", "<?php\nmodule D;\nfunction f() {}\n");
file_put_contents("$dir/b.php", "<?php\nmodule D;\nfunction f() {}\n");
file_put_contents("$dir/main.php", "<?php\nmodule D {}\nnamespace { require __DIR__ . '/a.php'; require __DIR__ . '/b.php'; }\n");
echo "two files: ", lint("module D;\nfunction f() {}"), ' ';
echo preg_replace('/ in \/.*/s', '', strstr((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg("$dir/main.php") . ' 2>&1'), 'Cannot')), "\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m485_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
block: Duplicate module member name "M\F" in module "M"; two members resolve to it - disambiguate one with `as`
block, ns blocks: Cannot redeclare function M\A\f() (previously declared in FILE:3)
block, own and ns: Cannot redeclare function M\f() (previously declared in FILE:3)
member file: Cannot redeclare function M\F() (previously declared in FILE:3)
member file class: Cannot redeclare class M\C (previously declared in FILE:3)
kinds do not clash: ok
other namespace ok: ok
two files: ok Cannot redeclare function D\f() (previously declared
