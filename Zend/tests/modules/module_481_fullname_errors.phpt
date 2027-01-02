--TEST--
Modules: module-file, namespace-block and namespace-name errors
--FILE--
<?php
function err(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'm481'); @unlink($f); $f .= '.php';
    file_put_contents($f, "<?php\n" . $code . "\n");
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    return preg_match('/(?:Fatal|Parse) error: (.*?)(?: \(previously declared in [^)]*\))? in \//', $out, $m) ? $m[1] : (str_contains($out, 'No syntax errors') ? 'ok' : trim($out));
}
foreach ([
    '-- module file top level --' => null,
    'code before'       => 'echo 1; module M {}',
    'code after'        => 'module M {} echo 1;',
    'declaration'       => 'module M {} class C {}',
    'namespace stmt'    => 'namespace N; module M {}',
    'module in ns blk'  => 'namespace N { module M {} }',
    'directive'         => 'module M {} module M;',
    'leading \\'        => 'module \N\M {}',
    'use/declare ok'    => 'declare(strict_types=1); use A\B; module M {} use C\D; namespace { }',
    '-- inside a namespace block in a module --' => null,
    'claim'             => 'module M { namespace module::A { public X; } }',
    'module'            => 'module M { namespace module::A { module I {} } }',
    'nested namespace'  => 'module M { namespace module::A { namespace module::B {} } }',
    'runtime code'      => 'module M { namespace module::A { echo 1; } }',
    'duplicate class'   => 'module M { namespace module::A { class X {} } namespace M\\A { class X {} } }',
    'duplicate function' => 'module M { namespace module::A { function f() {} } namespace M\\A { function f() {} } }',
    '-- namespace containment --'         => null,
    'not contained'     => 'module M { namespace X {} }',
    'other namespace'   => 'module M { namespace Other\A {} }',
    'global block'      => 'module M { namespace {} }',
    'own namespace'     => 'module M { namespace module:: { class C {} } }',
    'absolute ok'       => 'module M { namespace M\A { class C {} } }',
    'module:: outside'  => 'namespace module::A { }',
    'member: relative'  => "module O;\nnamespace A;\nclass C {}",
    'member: own'       => "module O;\nnamespace module::;\nclass C {}",
    'member: own abs'   => "module O;\nnamespace O;\nclass C {}",
    'member: absolute'  => "module O;\nnamespace O\\A;\nclass C {}",
    'member: bracketed' => "module O;\nnamespace module::A { class C {} }",
    '-- member files --' => null,
    'ns + nested'       => "module O;\nnamespace module::A;\nmodule I {}",
    'nested + decl'     => "module O;\nmodule I {}\nclass C {}",
    'nested + ns blk'   => "module O;\nmodule I {}\nnamespace X {}",
    'nested qualified'  => "module O;\nmodule A\\I {}\nmodule A\\J {}",
] as $name => $code) {
    echo $code === null ? "$name\n" : "$name: " . err($code) . "\n";
}
?>
--EXPECT--
-- module file top level --
code before: No code may exist outside of module {} or namespace {}
code after: No code may exist outside of module {} or namespace {}
declaration: No code may exist outside of module {} or namespace {}
namespace stmt: A module file cannot contain a namespace statement ("namespace N;"); use a namespace {} block, or name the module in full
module in ns blk: A module cannot be declared inside a namespace block; name it in full (module N\M {})
directive: A module membership declaration ("module M;") must be the first statement in the file
leading \: syntax error, unexpected fully qualified name "\N\M", expecting "::"
use/declare ok: ok
-- inside a namespace block in a module --
claim: syntax error, unexpected token "public"
module: A module cannot be declared inside a namespace block; qualify its name instead (module A\I {})
nested namespace: Namespace declarations cannot be nested
runtime code: Only declarations (class, interface, enum, trait, function, const) and use are allowed in a namespace block inside module M
duplicate class: Cannot redeclare class M\A\X
duplicate function: Cannot redeclare function M\A\f()
-- namespace containment --
not contained: Namespace X is not contained in module M
other namespace: Namespace Other\A is not contained in module M
global block: Namespace {} is not contained in module M; write namespace module:: {} for the module's own namespace
own namespace: ok
absolute ok: ok
module:: outside: Cannot use "module::A" outside a module
member: relative: Namespace A is not contained in module O
member: own: A namespace statement cannot name its own module (O); omit it
member: own abs: A namespace statement cannot name its own module (O); omit it
member: absolute: ok
member: bracketed: A module membership file's namespace must be unbracketed ("namespace module::A;")
-- member files --
ns + nested: A module membership file that declares nested modules cannot have a namespace; qualify the nested module's name instead (module A\I {})
nested + decl: Only module {} blocks, use and declare are allowed in a module membership file that declares nested modules ("module O;")
nested + ns blk: A module membership file that declares nested modules cannot have a namespace; qualify the nested module's name instead (module A\I {})
nested qualified: ok