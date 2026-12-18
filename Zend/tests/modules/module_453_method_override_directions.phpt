--TEST--
Modules: method visibility override pairs involving internal (instance and static), by subclass location
--DESCRIPTION--
Matrix of parent -> child visibility for methods: protected/private/public <-> internal, plus
internal -> internal, with the subclass in the same module, a nested module, another module, or
global code. Each row shows which f() the parent's own call reaches, or the error.
- No narrowing: public/protected -> internal and internal -> protected/private are rejected
  ("must be ... or weaker"); internal and protected grant different audiences.
- Sealed: an internal method can't be overridden outside M (M and nested modules may).
- Widening internal -> public: only by M itself, not by a nested module.
- internal -> internal in a nested module stays internal to M: the parent's call reaches it.
- private -> internal anywhere: the parent's own call reaches its private method (instance); a
  static call resolves the child's, as in PHP, and is then gated.
--FILE--
<?php
// Runs $code in a child process (link-time errors are fatal), forwarding the
// opcache caching settings this test runs under. The optimizer and JIT are pinned off: they
// resolve some of these calls/reads statically and disagree with the VM (module_459/460).
function sub(string $code): string {
    $args = ' -d opcache.file_update_protection=0 -d opcache.optimization_level=0 -d opcache.jit=disable';
    foreach (['opcache.enable', 'opcache.enable_cli', 'opcache.file_cache', 'opcache.file_cache_only'] as $k) {
        $v = ini_get($k);
        if ($v !== false && $v !== '') $args .= ' -d ' . escapeshellarg("$k=$v");
    }
    $t = tempnam(sys_get_temp_dir(), 'm45');
    file_put_contents("$t.php", "<?php\n" . $code);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n' . $args . ' ' . escapeshellarg("$t.php") . ' 2>&1');
    @unlink("$t.php"); @unlink($t);
    $out = preg_replace('~ in /\S+?(?:\(\d+\) : eval\(\)\'d code)?(?: on line \d+|:\d+)~', '', $out);
    if (preg_match('/^(.*?)(?:PHP )?Fatal error: (?:Uncaught Error: )?([^\n]*)/s', $out, $m)) {
        return (trim($m[1]) !== '' ? trim($m[1]) . ' / ' : '') . 'FATAL: ' . $m[2];
    }
    return trim($out);
}

// P (module M) declares f() with visibility $p and calls it through $this / static::;
// C redeclares it with visibility $c in: the same module, a nested module, another
// module, or global code. Prints which f() P::call() reached, or the error.
function pair(string $p, string $c, string $where, bool $static): string {
    $s = $static ? 'static ' : '';
    $call = $static ? 'return static::f();' : 'return $this->f();';
    $P = "public class P { $p {$s}function f() { return 'P'; } public {$s}function call() { $call } }";
    $C = "{$c} {$s}function f() { return 'C'; }";
    $run = fn(string $cls) => $static ? "echo $cls::call();" : "echo (new $cls)->call();";
    return sub(match ($where) {
        'same'   => "module M { $P public class C extends P { $C } } " . $run('M\C'),
        'nested' => "module M { $P public module N { public class C extends \\M\\P { $C } } } " . $run('M\N\C'),
        'other'  => "module M { $P } module O { public class C extends \\M\\P { $C } } " . $run('O\C'),
        'global' => "module M { $P } class C extends M\\P { $C } " . $run('C'),
    });
}

foreach ([false, true] as $static) {
    echo $static ? "== static methods ==\n" : "== instance methods ==\n";
    foreach ([
        ['protected', 'internal'], ['internal', 'protected'],
        ['private', 'internal'],   ['internal', 'private'],
        ['internal', 'public'],    ['public', 'internal'],
        ['internal', 'internal'],
    ] as [$p, $c]) {
        foreach (['same', 'nested', 'other', 'global'] as $where) {
            if ($c === 'internal' && $where === 'global') continue; // internal needs a module
            printf("%-9s -> %-9s %-6s : %s\n", $p, $c, $where, pair($p, $c, $where, $static));
        }
    }
}
?>
--EXPECT--
== instance methods ==
protected -> internal  same   : FATAL: Access level to M\C::f() must be protected (as in class M\P) or weaker
protected -> internal  nested : FATAL: Access level to M\N\C::f() must be protected (as in class M\P) or weaker
protected -> internal  other  : FATAL: Access level to O\C::f() must be protected (as in class M\P) or weaker
internal  -> protected same   : FATAL: Access level to M\C::f() must be internal (as in class M\P) or weaker
internal  -> protected nested : FATAL: Access level to M\N\C::f() must be internal (as in class M\P) or weaker
internal  -> protected other  : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> protected global : FATAL: Cannot override internal method M\P::f() from outside its module
private   -> internal  same   : P
private   -> internal  nested : P
private   -> internal  other  : P
internal  -> private   same   : FATAL: Access level to M\C::f() must be internal (as in class M\P) or weaker
internal  -> private   nested : FATAL: Access level to M\N\C::f() must be internal (as in class M\P) or weaker
internal  -> private   other  : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> private   global : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> public    same   : C
internal  -> public    nested : FATAL: Only module M may make internal method M\P::f() public
internal  -> public    other  : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> public    global : FATAL: Cannot override internal method M\P::f() from outside its module
public    -> internal  same   : FATAL: Access level to M\C::f() must be public (as in class M\P)
public    -> internal  nested : FATAL: Access level to M\N\C::f() must be public (as in class M\P)
public    -> internal  other  : FATAL: Access level to O\C::f() must be public (as in class M\P)
internal  -> internal  same   : C
internal  -> internal  nested : C
internal  -> internal  other  : FATAL: Cannot override internal method M\P::f() from outside its module
== static methods ==
protected -> internal  same   : FATAL: Access level to M\C::f() must be protected (as in class M\P) or weaker
protected -> internal  nested : FATAL: Access level to M\N\C::f() must be protected (as in class M\P) or weaker
protected -> internal  other  : FATAL: Access level to O\C::f() must be protected (as in class M\P) or weaker
internal  -> protected same   : FATAL: Access level to M\C::f() must be internal (as in class M\P) or weaker
internal  -> protected nested : FATAL: Access level to M\N\C::f() must be internal (as in class M\P) or weaker
internal  -> protected other  : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> protected global : FATAL: Cannot override internal method M\P::f() from outside its module
private   -> internal  same   : C
private   -> internal  nested : FATAL: Cannot call internal method M\N\C::f() from outside its module
private   -> internal  other  : FATAL: Cannot call internal method O\C::f() from outside its module
internal  -> private   same   : FATAL: Access level to M\C::f() must be internal (as in class M\P) or weaker
internal  -> private   nested : FATAL: Access level to M\N\C::f() must be internal (as in class M\P) or weaker
internal  -> private   other  : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> private   global : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> public    same   : C
internal  -> public    nested : FATAL: Only module M may make internal method M\P::f() public
internal  -> public    other  : FATAL: Cannot override internal method M\P::f() from outside its module
internal  -> public    global : FATAL: Cannot override internal method M\P::f() from outside its module
public    -> internal  same   : FATAL: Access level to M\C::f() must be public (as in class M\P)
public    -> internal  nested : FATAL: Access level to M\N\C::f() must be public (as in class M\P)
public    -> internal  other  : FATAL: Access level to O\C::f() must be public (as in class M\P)
internal  -> internal  same   : C
internal  -> internal  nested : C
internal  -> internal  other  : FATAL: Cannot override internal method M\P::f() from outside its module
