--TEST--
Modules: an internal method may not override or implement a public one (like private/protected)
--FILE--
<?php
function lint(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'mnr') . '.php';
    /* an inline member is declared, and linked, on its first lookup */
    file_put_contents($f, "<?php\n" . $code . "\nclass_exists('M\\\\C');");
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    return preg_match('/Fatal error: (.*) in \//', $out, $m) ? $m[1] : 'ok';
}
foreach ([
    'module M { class P { public function f() {} } class C extends P { internal function f() {} } }',
    'module M { interface I { function f(); } class C implements I { internal function f() {} } }',
    'module M { abstract class A { abstract public function f(); } class C extends A { internal function f() {} } }',
    'module M { interface I { internal function f(); } class C implements I { internal function f() {} } }',
    'module M { class P { internal function f() {} } class C extends P { public function f() {} } }',
    'module M { trait T { public function f() {} } class C { use T { f as internal; } } }',
] as $code) {
    echo lint($code), "\n";
}
?>
--EXPECT--
Access level to M\C::f() must be public (as in class M\P)
Access level to M\C::f() must be public (as in class M\I)
Access level to M\C::f() must be public (as in class M\A)
ok
ok
ok
