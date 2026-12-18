--TEST--
Modules: members redeclared internal (nested or other module) -- VM vs function JIT
--DESCRIPTION--
Nested modules count as inside M, so a class in M\N may redeclare M\P's internal or
internal(set) member. The redeclaration re-homes the member to M\N, so M's own reads, writes and
calls are then denied by the VM. Flagged: the function JIT binds $this->v in P (and $p->v for a
P-typed parameter) to M\P's property info and allows the access. It does the same when another
module narrows a public/protected property to internal. Methods are denied in every mode.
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

// An internal(set) property of M\P redeclared (still internal(set)) in nested module M\N links,
// because nested modules count as inside M. The redeclaration re-homes the write capability to
// M\N, so M's own writes (from P's methods or from a module function) are denied by the VM.
$M = 'module M { public class P { public internal(set) int $v = 1; public function set(int $x) { $this->v = $x; return $this->v; } } '
    . 'public function write(P $p, int $x) { $p->v = $x; return $p->v; } '
    . 'public module N { public class C extends \M\P { public internal(set) int $v = 5; } } } ';
// flagged: denied by the VM, allowed by the function JIT (statically bound to M\P::$v's info)
modes('P::set() on nested child', $M . 'echo (new M\N\C)->set(3);');
modes('M\write() on nested child', $M . 'echo M\write(new M\N\C, 3);');
// a plain internal property and an internal method, redeclared the same way, for comparison
modes('internal prop, P::get() on nested child', 'module M { public class P { internal int $v = 1; public function get() { return $this->v; } } public module N { public class C extends \M\P { internal int $v = 5; } } } echo (new M\N\C)->get();');
// the function JIT's static binding also skips the gate when a child in ANOTHER module narrows
// a member to internal (accepted at link time; see module_455)
modes('public->internal prop in other module, P::get()', 'module M { public class P { public int $v = 1; public function get() { return $this->v; } } } module O { public class C extends \M\P { internal int $v = 2; } } echo (new O\C)->get();');
modes('protected->internal prop in other module, P::get()', 'module M { public class P { protected int $v = 1; public function get() { return $this->v; } } } module O { public class C extends \M\P { internal int $v = 2; } } echo (new O\C)->get();');
modes('internal method, P::call() on nested child', 'module M { public class P { internal function f() { return "P"; } public function call() { return $this->f(); } } public module N { public class C extends \M\P { internal function f() { return "N"; } } } } echo (new M\N\C)->call();');
?>
--EXPECT--
P::set() on nested child [vm]: Cannot modify internal(set) property M\N\C::$v from scope M\N\C
P::set() on nested child [opcache O0]: Cannot modify internal(set) property M\N\C::$v from scope M\N\C
P::set() on nested child [opcache]: Cannot modify internal(set) property M\N\C::$v from scope M\N\C
P::set() on nested child [jit tracing]: Cannot modify internal(set) property M\N\C::$v from scope M\N\C
P::set() on nested child [jit function]: 3
M\write() on nested child [vm]: Cannot modify internal(set) property M\N\C::$v from global scope
M\write() on nested child [opcache O0]: Cannot modify internal(set) property M\N\C::$v from global scope
M\write() on nested child [opcache]: Cannot modify internal(set) property M\N\C::$v from global scope
M\write() on nested child [jit tracing]: Cannot modify internal(set) property M\N\C::$v from global scope
M\write() on nested child [jit function]: Cannot modify internal(set) property M\N\C::$v from global scope
internal prop, P::get() on nested child [vm]: Cannot access internal module property M\N\C::$v from outside its module
internal prop, P::get() on nested child [opcache O0]: Cannot access internal module property M\N\C::$v from outside its module
internal prop, P::get() on nested child [opcache]: Cannot access internal module property M\N\C::$v from outside its module
internal prop, P::get() on nested child [jit tracing]: Cannot access internal module property M\N\C::$v from outside its module
internal prop, P::get() on nested child [jit function]: 5
public->internal prop in other module, P::get() [vm]: Cannot access internal module property O\C::$v from outside its module
public->internal prop in other module, P::get() [opcache O0]: Cannot access internal module property O\C::$v from outside its module
public->internal prop in other module, P::get() [opcache]: Cannot access internal module property O\C::$v from outside its module
public->internal prop in other module, P::get() [jit tracing]: Cannot access internal module property O\C::$v from outside its module
public->internal prop in other module, P::get() [jit function]: 2
protected->internal prop in other module, P::get() [vm]: Cannot access internal module property O\C::$v from outside its module
protected->internal prop in other module, P::get() [opcache O0]: Cannot access internal module property O\C::$v from outside its module
protected->internal prop in other module, P::get() [opcache]: Cannot access internal module property O\C::$v from outside its module
protected->internal prop in other module, P::get() [jit tracing]: Cannot access internal module property O\C::$v from outside its module
protected->internal prop in other module, P::get() [jit function]: 2
internal method, P::call() on nested child [vm]: Cannot call internal method M\N\C::f() from outside its module
internal method, P::call() on nested child [opcache O0]: Cannot call internal method M\N\C::f() from outside its module
internal method, P::call() on nested child [opcache]: Cannot call internal method M\N\C::f() from outside its module
internal method, P::call() on nested child [jit tracing]: Cannot call internal method M\N\C::f() from outside its module
internal method, P::call() on nested child [jit function]: Cannot call internal method M\N\C::f() from outside its module
