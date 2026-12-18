--TEST--
Modules: members redeclared internal (nested or other module) -- VM vs function JIT
--DESCRIPTION--
Nested modules count as inside M, so a class in M\N may redeclare M\P's internal or
internal(set) member. The redeclaration stays internal to M, so M's own reads, writes and calls
reach it. Another module may not narrow a public/protected property to internal (a link error).
Each scenario runs under every engine mode: the VM, the optimizer and the JIT must agree (the
function JIT binds $this->v in P to M\P's property info).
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

// An internal(set) property of M\P redeclared (still internal(set)) in nested module M\N stays
// internal(set) to M: M's own writes (from P's methods or from a module function) work.
$M = 'module M { public class P { public internal(set) int $v = 1; public function set(int $x) { $this->v = $x; return $this->v; } } '
    . 'public function write(P $p, int $x) { $p->v = $x; return $p->v; } '
    . 'public module N { public class C extends \M\P { public internal(set) int $v = 5; } } } ';
modes('P::set() on nested child', $M . 'echo (new M\N\C)->set(3);');
modes('M\write() on nested child', $M . 'echo M\write(new M\N\C, 3);');
// a plain internal property and an internal method, redeclared the same way, for comparison
modes('internal prop, P::get() on nested child', 'module M { public class P { internal int $v = 1; public function get() { return $this->v; } } public module N { public class C extends \M\P { internal int $v = 5; } } } echo (new M\N\C)->get();');
// a child in ANOTHER module may not narrow a member to internal (see module_455)
modes('public->internal prop in other module, P::get()', 'module M { public class P { public int $v = 1; public function get() { return $this->v; } } } module O { public class C extends \M\P { internal int $v = 2; } } echo (new O\C)->get();');
modes('protected->internal prop in other module, P::get()', 'module M { public class P { protected int $v = 1; public function get() { return $this->v; } } } module O { public class C extends \M\P { internal int $v = 2; } } echo (new O\C)->get();');
modes('internal method, P::call() on nested child', 'module M { public class P { internal function f() { return "P"; } public function call() { return $this->f(); } } public module N { public class C extends \M\P { internal function f() { return "N"; } } } } echo (new M\N\C)->call();');
?>
--EXPECT--
P::set() on nested child [vm]: 3
P::set() on nested child [opcache O0]: 3
P::set() on nested child [opcache]: 3
P::set() on nested child [jit tracing]: 3
P::set() on nested child [jit function]: 3
M\write() on nested child [vm]: 3
M\write() on nested child [opcache O0]: 3
M\write() on nested child [opcache]: 3
M\write() on nested child [jit tracing]: 3
M\write() on nested child [jit function]: 3
internal prop, P::get() on nested child [vm]: 5
internal prop, P::get() on nested child [opcache O0]: 5
internal prop, P::get() on nested child [opcache]: 5
internal prop, P::get() on nested child [jit tracing]: 5
internal prop, P::get() on nested child [jit function]: 5
public->internal prop in other module, P::get() [vm]: Access level to O\C::$v must be public (as in class M\P)
public->internal prop in other module, P::get() [opcache O0]: Access level to O\C::$v must be public (as in class M\P)
public->internal prop in other module, P::get() [opcache]: Access level to O\C::$v must be public (as in class M\P)
public->internal prop in other module, P::get() [jit tracing]: Access level to O\C::$v must be public (as in class M\P)
public->internal prop in other module, P::get() [jit function]: Access level to O\C::$v must be public (as in class M\P)
protected->internal prop in other module, P::get() [vm]: Access level to O\C::$v must be protected (as in class M\P) or weaker
protected->internal prop in other module, P::get() [opcache O0]: Access level to O\C::$v must be protected (as in class M\P) or weaker
protected->internal prop in other module, P::get() [opcache]: Access level to O\C::$v must be protected (as in class M\P) or weaker
protected->internal prop in other module, P::get() [jit tracing]: Access level to O\C::$v must be protected (as in class M\P) or weaker
protected->internal prop in other module, P::get() [jit function]: Access level to O\C::$v must be protected (as in class M\P) or weaker
internal method, P::call() on nested child [vm]: N
internal method, P::call() on nested child [opcache O0]: N
internal method, P::call() on nested child [opcache]: N
internal method, P::call() on nested child [jit tracing]: N
internal method, P::call() on nested child [jit function]: N
