--TEST--
Modules: a public class implementing an internal interface's internal method, extended from outside
--DESCRIPTION--
A same-module public class implements an internal interface's internal method. A global subclass
that does not override the method works, and the interface is observable through instanceof.
Overriding the still-internal method from outside is sealed. Flagged: once a module class has
widened the method to public, an outside subclass may override it, and the module's own
dispatch through the internal interface then runs outside code.
--FILE--
<?php
module M {
    internal interface I { internal function f(); }
    public function call(I $i) { return $i->f(); }
    // public class implementing an internal interface's internal method, kept internal
    public class Keep implements I { internal function f() { return "Keep"; } public function go() { return $this->f(); } }
    // ... or widened to public (allowed: internal -> public widening)
    public class Wide implements I { public function f() { return "Wide"; } }
}

// extended from global code without overriding: works, I is observable
class GKeep extends M\Keep {}
$g = new GKeep;
echo $g->go(), " ", M\call($g), " ", var_export($g instanceof M\I, true), "\n";
try { $g->f(); } catch (Error $e) { echo $e->getMessage(), "\n"; }

// flagged: once a module class widened f() to public, an outside subclass may override it,
// and the module's own dispatch through the internal interface now runs outside code
class GWide extends M\Wide { public function f() { return "GWide (outside override)"; } }
echo M\call(new GWide), "\n";

// Runs $code in a child process (link-time errors are fatal), forwarding the
// opcache settings this test runs under. Returns output, or the fatal message.
function sub(string $code): string {
    $args = ' -d opcache.file_update_protection=0';
    foreach (['opcache.enable', 'opcache.enable_cli', 'opcache.file_cache', 'opcache.file_cache_only',
              'opcache.jit', 'opcache.jit_buffer_size', 'opcache.optimization_level'] as $k) {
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

echo "-- overriding the kept-internal f() from outside --\n";
$M = 'module M { internal interface I { internal function f(); } public class Keep implements I { internal function f() {} } } ';
echo sub($M . 'class G extends M\Keep { public function f() {} }'), "\n";
echo sub($M . 'module O { public class G extends \M\Keep { internal function f() {} } } class_exists("O\\\\G");'), "\n";
// global code may not implement the internal interface directly
echo sub($M . 'class G implements M\I { public function f() {} }'), "\n";
?>
--EXPECT--
Keep Keep true
Cannot call internal method M\Keep::f() from outside its module
GWide (outside override)
-- overriding the kept-internal f() from outside --
FATAL: Cannot override internal method M\Keep::f() from outside its module
FATAL: Cannot override internal method M\Keep::f() from outside its module
FATAL: Cannot access internal module member "M\I" from outside its module
