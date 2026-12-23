--TEST--
Modules: trait rules, internal(set) on internal, and membership files
--FILE--
<?php
function sub(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'm473') . '.php';
    file_put_contents($f, "<?php\n" . $code);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    return preg_match('/Fatal error: ([^\n]*?) in (?:\/|[A-Z]:)/', $out, $m) ? $m[1] : trim($out);
}
foreach ([
    'trait ref' => 'module M { internal class H {} public trait T { function f() { return new H; } } }',
    'trait module::' => 'module M { internal class H {} public trait T { function f() { return new module::H; } } }',
    'trait public ref' => 'module M { public class P {} public trait T { function f() { return new P; } } } echo "ok";',
    'internal trait in nested module' => 'module M { internal trait T {} public module N { public class U { use \\M\\T; } } } class_exists("M\\\\N\\\\U");',
    'internal internal(set)' => 'module M { class C { internal internal(set) int $x; } }',
    'code in member file' => "module M;\necho 1;",
    'second directive' => "module M;\nmodule N;",
] as $name => $code) {
    echo "$name: ", sub($code), "\n";
}
?>
--EXPECT--
trait ref: A public trait's body may reference only public members of its module: "M\H" is not a public member of module "M" (the reference fails when the trait is used outside the module). \-qualify a global name, or declare the trait `internal`
trait module::: A public trait's body may reference only public members of its module: "M\H" is not a public member of module "M" (the reference fails when the trait is used outside the module). \-qualify a global name, or declare the trait `internal`
trait public ref: ok
internal trait in nested module: Uncaught Error: Only module M may use internal trait M\T
internal internal(set): Cannot combine internal and internal(set) on the same property
code in member file: Only declarations (module, class, interface, enum, trait, function, const), use, declare, and namespace blocks are allowed in a module membership file ("module M;")
second directive: This file already declares membership in module "M"
