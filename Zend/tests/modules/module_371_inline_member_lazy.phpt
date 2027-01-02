--TEST--
Modules: inline class members are declared on their first lookup; their names are the module's
--DESCRIPTION--
A module definition's inline classes are declared when first looked up, not when the definition
runs (like a member file that is autoloaded). One that fails to link (its parent is missing) is
tried again on the next lookup. A class of the same name that isn't the member is an error,
whether it exists before the definition loads or is declared after.
--FILE--
<?php
namespace {
    // opcache.preload declares inline members at startup; xor keeps one expectation for both modes.
    function lazy(bool $declared): bool { return $declared xor (bool) ini_get('opcache.preload'); }
    function sub(string $code): string {
        $f = tempnam(sys_get_temp_dir(), 'm371'); @unlink($f); $f .= '.php';
        file_put_contents($f, "<?php\n" . $code);
        $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($f) . ' 2>&1');
        @unlink($f);
        if (preg_match('/Fatal error: (?:Uncaught Error: )?([^\n]*?)(?: in \/| in [A-Z]:)/', $out, $m)) {
            return "FATAL: $m[1]";
        }
        $out = preg_replace('/Warning: ([^\n]*?) in (?:\/|[A-Z]:)[^\n]* on line \d+/', 'WARNING: $1', $out);
        return preg_replace('/\n+/', ' / ', trim($out));
    }
}

module M {
    public class A {}
    public class B extends \Later {}
    public interface I {}
}

namespace {
    var_dump(lazy(class_exists('M\A', false)));
    var_dump(class_exists('M\A'), class_exists('M\A', false));
    try { new M\B; } catch (Error $e) { echo $e->getMessage(), "\n"; }
    eval('class Later {}');
    echo get_parent_class(new M\B), "\n";
    var_dump(lazy(interface_exists('M\I', false)));
    echo implode(',', (new ReflectionModule('M'))->getInterfaceNames()), "\n";
    var_dump(interface_exists('M\I', false));

    echo "-- collisions --\n";
    echo sub('namespace K { class C {} } module K { public class C {} } namespace { echo "LEAK"; }'), "\n";
    echo sub('module K { public class C {} } namespace { eval("namespace K; class C {}"); echo "LEAK"; }'), "\n";
    echo sub('module K { public class C {} } namespace { class X {} var_dump(class_alias("X", "K\\\\C")); echo get_class(new K\\C); }'), "\n";
    echo sub('module K { public class C {} } namespace { class_exists("K\\\\C"); eval("namespace K; class C {}"); echo "LEAK"; }'), "\n";
}
--EXPECT--
bool(false)
bool(true)
bool(true)
Class "Later" not found
Later
bool(false)
M\I
bool(true)
-- collisions --
FATAL: Claimed symbol "K\C" exists, but is not a module member
FATAL: Cannot declare "K\C": module "K" claims it, and this declaration is not a module member
WARNING: Cannot declare "K\C": module "K" claims it, and this declaration is not a module member / bool(false) / K\C
FATAL: Cannot declare "K\C": module "K" claims it, and this declaration is not a module member
