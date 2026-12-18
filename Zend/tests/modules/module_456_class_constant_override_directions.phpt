--TEST--
Modules: class constant visibility override pairs involving internal, by subclass location
--DESCRIPTION--
Matrix of parent -> child visibility for class constants. Each row shows static::K read by the
parent, then the outside read of C::K. Same rules as for methods and properties (module_453/455):
no narrowing to or from internal, sealed outside M, widened to public only by M, and a nested
internal redeclaration stays internal to M.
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

// P (module M) declares K with visibility $p and reads static::K; C redeclares K with
// visibility $c. Prints "P::k() C::K" or the error.
function pair(string $p, string $c, string $where): string {
    $P = "public class P { $p const K = 1; public static function k() { return static::K; } }";
    $C = "$c const K = 2;";
    $run = fn($cls) => "echo $cls::k(); try { echo ' ', $cls::K; } catch (Error \$e) { echo ' ', \$e->getMessage(); }";
    return sub(match ($where) {
        'same'   => "module M { $P public class C extends P { $C } } " . $run('M\C'),
        'nested' => "module M { $P public module N { public class C extends \\M\\P { $C } } } " . $run('M\N\C'),
        'other'  => "module M { $P } module O { public class C extends \\M\\P { $C } } " . $run('O\C'),
        'global' => "module M { $P } class C extends M\\P { $C } " . $run('C'),
    });
}

foreach ([
    ['protected', 'internal'], ['internal', 'protected'],
    ['private', 'internal'],   ['internal', 'private'],
    ['internal', 'public'],    ['public', 'internal'],
    ['internal', 'internal'],
] as [$p, $c]) {
    foreach (['same', 'nested', 'other', 'global'] as $where) {
        if ($c === 'internal' && $where === 'global') continue;
        printf("%-9s -> %-9s %-6s : %s\n", $p, $c, $where, pair($p, $c, $where));
    }
}

echo "-- final internal const --\n";
echo sub('module M { public class P { final internal const K = 1; } } class C extends M\P { public const K = 2; }'), "\n";
echo "-- inherited (not redeclared) internal const, read via the global child --\n";
echo sub('module M { public class P { internal const K = 1; } } class C extends M\P {} echo C::K;'), "\n";
?>
--EXPECT--
protected -> internal  same   : FATAL: Access level to M\C::K must be protected (as in class M\P) or weaker
protected -> internal  nested : FATAL: Access level to M\N\C::K must be protected (as in class M\P) or weaker
protected -> internal  other  : FATAL: Access level to O\C::K must be protected (as in class M\P) or weaker
internal  -> protected same   : FATAL: Access level to M\C::K must be internal (as in class M\P) or weaker
internal  -> protected nested : FATAL: Access level to M\N\C::K must be internal (as in class M\P) or weaker
internal  -> protected other  : FATAL: Cannot override internal constant M\P::K from outside its module
internal  -> protected global : FATAL: Cannot override internal constant M\P::K from outside its module
private   -> internal  same   : 2  Cannot access internal module constant M\C::K from outside its module
private   -> internal  nested : FATAL: Cannot access internal module constant M\N\C::K from outside its module
private   -> internal  other  : FATAL: Cannot access internal module constant O\C::K from outside its module
internal  -> private   same   : FATAL: Access level to M\C::K must be internal (as in class M\P) or weaker
internal  -> private   nested : FATAL: Access level to M\N\C::K must be internal (as in class M\P) or weaker
internal  -> private   other  : FATAL: Cannot override internal constant M\P::K from outside its module
internal  -> private   global : FATAL: Cannot override internal constant M\P::K from outside its module
internal  -> public    same   : 2 2
internal  -> public    nested : FATAL: Only module M may make internal constant M\P::K public
internal  -> public    other  : FATAL: Cannot override internal constant M\P::K from outside its module
internal  -> public    global : FATAL: Cannot override internal constant M\P::K from outside its module
public    -> internal  same   : FATAL: Access level to M\C::K must be public (as in class M\P)
public    -> internal  nested : FATAL: Access level to M\N\C::K must be public (as in class M\P)
public    -> internal  other  : FATAL: Access level to O\C::K must be public (as in class M\P)
internal  -> internal  same   : 2  Cannot access internal module constant M\C::K from outside its module
internal  -> internal  nested : 2  Cannot access internal module constant M\N\C::K from outside its module
internal  -> internal  other  : FATAL: Cannot override internal constant M\P::K from outside its module
-- final internal const --
FATAL: C::K cannot override final constant M\P::K
-- inherited (not redeclared) internal const, read via the global child --
FATAL: Cannot access internal module constant M\P::K from outside its module
