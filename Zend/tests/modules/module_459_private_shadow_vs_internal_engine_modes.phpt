--TEST--
Modules: private parent member redeclared internal outside the module -- VM vs optimizer vs JIT
--DESCRIPTION--
P::call() runs $this->priv() from P's scope. PHP resolves the calling scope's private member
before the child's redeclaration, so P::priv is expected (compare the vanilla row), also when the
child redeclares the member as internal in a module P's module can't reach. Each scenario runs in
a child process under every engine mode, regardless of this test's own settings: the VM, the
optimizer and the JIT must agree.
--FILE--
<?php
// Runs $code in a child process under each engine mode explicitly (independent of the
// settings this test itself runs under) and prints the outcome per mode.
function modes(string $label, string $code): void {
    $t = tempnam(sys_get_temp_dir(), 'm46');
    file_put_contents("$t.php", "<?php\n" . $code);
    foreach ([
        'vm'           => '-d opcache.enable_cli=0',
        'opcache O0'   => '-d opcache.enable_cli=1 -d opcache.optimization_level=0',
        'opcache'      => '-d opcache.enable_cli=1 -d opcache.jit=disable',
        'jit tracing'  => '-d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=16M',
        'jit function' => '-d opcache.enable_cli=1 -d opcache.jit=function -d opcache.jit_buffer_size=16M',
    ] as $mode => $ini) {
        $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . " -n -d opcache.file_update_protection=0 $ini " . escapeshellarg("$t.php") . ' 2>&1');
        $out = preg_replace('~ in /\S+?(?: on line \d+|:\d+)~', '', $out);
        $out = preg_match('/Fatal error: (?:Uncaught Error: )?([^\n]*)/', $out, $m) ? $m[1] : trim($out);
        printf("%s [%s]: %s\n", $label, $mode, $out);
    }
    @unlink("$t.php"); @unlink($t);
}

// P::call() runs $this->priv() from P's scope. PHP resolves a private method of the calling
// scope before looking at the child's redeclaration, so P::priv is expected (cf. the vanilla row).
$P = 'module M { public class P { private function priv() { return "P::priv"; } public function call() { return $this->priv(); } } } ';
modes('vanilla private->public, other module', $P . 'module O { public class C extends \M\P { public function priv() { return "C"; } } } echo (new O\C)->call();');
modes('private->internal, same module', 'module M { public class P { private function priv() { return "P::priv"; } public function call() { return $this->priv(); } } public class C extends P { internal function priv() { return "C"; } } } echo (new M\C)->call();');
modes('private->internal, other module', $P . 'module O { public class C extends \M\P { internal function priv() { return "C"; } } } echo (new O\C)->call();');
modes('private->internal, nested module', 'module M { public class P { private function priv() { return "P::priv"; } public function call() { return $this->priv(); } } public module N { public class C extends \M\P { internal function priv() { return "C"; } } } } echo (new M\N\C)->call();');
// the same shape for a property
modes('property private->internal, other module', 'module M { public class P { private int $v = 1; public function get() { return $this->v; } } } module O { public class C extends \M\P { internal int $v = 2; } } echo (new O\C)->get();');
?>
--EXPECT--
vanilla private->public, other module [vm]: P::priv
vanilla private->public, other module [opcache O0]: P::priv
vanilla private->public, other module [opcache]: P::priv
vanilla private->public, other module [jit tracing]: P::priv
vanilla private->public, other module [jit function]: P::priv
private->internal, same module [vm]: P::priv
private->internal, same module [opcache O0]: P::priv
private->internal, same module [opcache]: P::priv
private->internal, same module [jit tracing]: P::priv
private->internal, same module [jit function]: P::priv
private->internal, other module [vm]: P::priv
private->internal, other module [opcache O0]: P::priv
private->internal, other module [opcache]: P::priv
private->internal, other module [jit tracing]: P::priv
private->internal, other module [jit function]: P::priv
private->internal, nested module [vm]: P::priv
private->internal, nested module [opcache O0]: P::priv
private->internal, nested module [opcache]: P::priv
private->internal, nested module [jit tracing]: P::priv
private->internal, nested module [jit function]: P::priv
property private->internal, other module [vm]: 1
property private->internal, other module [opcache O0]: 1
property private->internal, other module [opcache]: 1
property private->internal, other module [jit tracing]: 1
property private->internal, other module [jit function]: 1
