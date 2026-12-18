--TEST--
Modules: property visibility override pairs involving internal (typed, promoted, static), by subclass location
--DESCRIPTION--
Matrix of parent -> child visibility for typed, promoted-constructor and static properties.
Each row shows the parent's own read (P::get()), or the error. Flagged rows:
- public -> internal is accepted (methods reject it; PHP rejects public -> protected).
- protected -> internal is accepted; the parent's read then fails outside the child's module.
- internal -> protected/private report "must be public".
- internal -> internal in a nested module links, but the parent's read is denied.
- private -> internal (instance) outside the module denies the parent's own private read.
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

// P (module M) declares $v with visibility $p and reads it in get(); C redeclares it with
// visibility $c (typed / promoted ctor param / static). Prints P::get() or the error.
function pair(string $p, string $c, string $where, string $kind): string {
    [$P, $C, $run] = match ($kind) {
        'typed'    => ["public class P { $p int \$v = 1; public function get() { return \$this->v; } }",
                       "$c int \$v = 2;", fn($cls) => "echo (new $cls)->get();"],
        'promoted' => ["public class P { public function __construct($p int \$v = 1) {} public function get() { return \$this->v; } }",
                       "public function __construct($c int \$v = 2) { parent::__construct(); }", fn($cls) => "echo (new $cls)->get();"],
        'static'   => ["public class P { $p static int \$v = 1; public static function get() { return static::\$v; } }",
                       "$c static int \$v = 2;", fn($cls) => "echo $cls::get();"],
    };
    return sub(match ($where) {
        'same'   => "module M { $P public class C extends P { $C } } " . $run('M\C'),
        'nested' => "module M { $P public module N { public class C extends \\M\\P { $C } } } " . $run('M\N\C'),
        'other'  => "module M { $P } module O { public class C extends \\M\\P { $C } } " . $run('O\C'),
        'global' => "module M { $P } class C extends M\\P { $C } " . $run('C'),
    });
}

foreach (['typed', 'promoted', 'static'] as $kind) {
    echo "== $kind ==\n";
    foreach ([
        ['protected', 'internal'], ['internal', 'protected'],
        ['private', 'internal'],   ['internal', 'private'],
        ['internal', 'public'],    ['public', 'internal'],
        ['internal', 'internal'],
    ] as [$p, $c]) {
        foreach (['same', 'nested', 'other', 'global'] as $where) {
            if ($c === 'internal' && $where === 'global') continue;
            printf("%-9s -> %-9s %-6s : %s\n", $p, $c, $where, pair($p, $c, $where, $kind));
        }
    }
}
?>
--EXPECT--
== typed ==
protected -> internal  same   : 2
protected -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
protected -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> protected same   : FATAL: Access level to M\C::$v must be public (as in class M\P)
internal  -> protected nested : FATAL: Access level to M\N\C::$v must be public (as in class M\P)
internal  -> protected other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> protected global : FATAL: Cannot override internal property M\P::$v from outside its module
private   -> internal  same   : 1
private   -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
private   -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> private   same   : FATAL: Access level to M\C::$v must be public (as in class M\P)
internal  -> private   nested : FATAL: Access level to M\N\C::$v must be public (as in class M\P)
internal  -> private   other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> private   global : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> public    same   : 2
internal  -> public    nested : 2
internal  -> public    other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> public    global : FATAL: Cannot override internal property M\P::$v from outside its module
public    -> internal  same   : 2
public    -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
public    -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> internal  same   : 2
internal  -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
internal  -> internal  other  : FATAL: Cannot override internal property M\P::$v from outside its module
== promoted ==
protected -> internal  same   : 1
protected -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
protected -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> protected same   : FATAL: Access level to M\C::$v must be public (as in class M\P)
internal  -> protected nested : FATAL: Access level to M\N\C::$v must be public (as in class M\P)
internal  -> protected other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> protected global : FATAL: Cannot override internal property M\P::$v from outside its module
private   -> internal  same   : 1
private   -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
private   -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> private   same   : FATAL: Access level to M\C::$v must be public (as in class M\P)
internal  -> private   nested : FATAL: Access level to M\N\C::$v must be public (as in class M\P)
internal  -> private   other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> private   global : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> public    same   : 1
internal  -> public    nested : 1
internal  -> public    other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> public    global : FATAL: Cannot override internal property M\P::$v from outside its module
public    -> internal  same   : 1
public    -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
public    -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> internal  same   : 1
internal  -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
internal  -> internal  other  : FATAL: Cannot override internal property M\P::$v from outside its module
== static ==
protected -> internal  same   : 2
protected -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
protected -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> protected same   : FATAL: Access level to M\C::$v must be public (as in class M\P)
internal  -> protected nested : FATAL: Access level to M\N\C::$v must be public (as in class M\P)
internal  -> protected other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> protected global : FATAL: Cannot override internal property M\P::$v from outside its module
private   -> internal  same   : 2
private   -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
private   -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> private   same   : FATAL: Access level to M\C::$v must be public (as in class M\P)
internal  -> private   nested : FATAL: Access level to M\N\C::$v must be public (as in class M\P)
internal  -> private   other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> private   global : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> public    same   : 2
internal  -> public    nested : 2
internal  -> public    other  : FATAL: Cannot override internal property M\P::$v from outside its module
internal  -> public    global : FATAL: Cannot override internal property M\P::$v from outside its module
public    -> internal  same   : 2
public    -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
public    -> internal  other  : FATAL: Cannot access internal module property O\C::$v from outside its module
internal  -> internal  same   : 2
internal  -> internal  nested : FATAL: Cannot access internal module property M\N\C::$v from outside its module
internal  -> internal  other  : FATAL: Cannot override internal property M\P::$v from outside its module
