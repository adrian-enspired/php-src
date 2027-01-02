--TEST--
Modules: a module membership file ("module M;") may only contain declarations; non-declaration statements (variables, imperative code) are a compile error (they would leak to global scope)
--DESCRIPTION--
The module boundary scopes declarations to the module. A top-level variable or any
imperative statement in a membership file is not module-scoped and would silently
land in the global scope. Such a file is rejected at compile time.
Class-like declarations, functions (M\f), constants (M\K), use imports, declare(), nested
module blocks and a single `namespace module::Sub;` statement are allowed; namespace blocks are
not.
--FILE--
<?php
function lint(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'mbr'); @unlink($f); $f .= '.php';
    file_put_contents($f, "<?php\n" . $code);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    return $out;
}
function reject(string $label, string $code, string $needle): void {
    $out = lint($code);
    echo str_contains($out, $needle) ? "reject ok: $label\n" : "REJECT FAIL: $label -> $out\n";
}
function allow(string $label, string $code): void {
    $out = lint($code);
    echo str_contains($out, 'No syntax errors') ? "allow ok:  $label\n" : "ALLOW FAIL: $label -> $out\n";
}

reject('variable',    "module M;\n\$x = 5;\n",                  'allowed in a module membership file');
reject('echo',        "module M;\necho \"hi\";\n",              'allowed in a module membership file');
reject('if-block',    "module M;\nif (true) { class C {} }\n",  'allowed in a module membership file');
reject('nested+class', "module O;\nmodule I {}\nclass C {}\n",  'that declares nested modules');
reject('nested+ns',   "module O;\nnamespace module::A;\nmodule I {}\n", 'cannot have a namespace');
reject('relative ns', "module M;\nnamespace Bar;\nclass D {}\n",  'Namespace Bar is not contained in module M');
reject('own ns',      "module M;\nnamespace module::;\nclass D {}\n", 'cannot name its own module');
reject('bracketed ns',"module M;\nnamespace module::A { class D {} }\n", 'must be unbracketed');

allow('class',        "module M;\nclass C {}\n");
allow('function',     "module M;\nfunction f() {}\n");
allow('const',        "module M;\nconst K = 1;\n");
allow('interface',    "module M;\ninterface I {}\n");
allow('enum',         "module M;\nenum E { case A; }\n");
allow('trait',        "module M;\ntrait T {}\n");
allow('declare+use',  "declare(strict_types=1);\nmodule M;\nuse Other\\Thing;\nclass C {}\n");
allow('nested module',"module Outer;\nmodule Inner { public class G {} }\n");
allow('namespace',    "module M;\nnamespace module::Bar;\nclass D {}\n");
?>
--EXPECT--
reject ok: variable
reject ok: echo
reject ok: if-block
reject ok: nested+class
reject ok: nested+ns
reject ok: relative ns
reject ok: own ns
reject ok: bracketed ns
allow ok:  class
allow ok:  function
allow ok:  const
allow ok:  interface
allow ok:  enum
allow ok:  trait
allow ok:  declare+use
allow ok:  nested module
allow ok:  namespace
