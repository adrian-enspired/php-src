--TEST--
Modules: a module's constant may not be declared by anything but the module
--DESCRIPTION--
Inline module constants become namespaced constants on their first lookup. A constant of the same
name declared by anything else after the module loads is refused as a constant already defined is
(E_WARNING; define() returns false), not a silent replacement (which would also bypass the internal
gate). One declared before the module loads makes the module fail.
--FILE--
<?php
function sub(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'm372'); @unlink($f); $f .= '.php';
    file_put_contents($f, "<?php\n" . $code);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    if (preg_match('/Fatal error: (?:Uncaught Error: )?([^\n]*?)(?: in \/| in [A-Z]:)/', $out, $m)) {
        return "FATAL: $m[1]";
    }
    $out = preg_replace('/Warning: ([^\n]*?) in (?:\/|[A-Z]:)[^\n]* on line \d+/', 'WARNING: $1', $out);
    return preg_replace('/\n+/', ' / ', trim($out));
}
$M = 'module M { internal const K = 1; public const L = 1; public function k() { return K; } } ';
echo sub($M . 'namespace { var_dump(define("M\\\\K", 2)); echo M\k(); }'), "\n";
echo sub($M . 'namespace { var_dump(define("M\\\\L", 2)); echo \M\L; }'), "\n";
echo sub($M . 'namespace { eval("namespace M; const L = 2;"); echo \M\L; }'), "\n";
echo sub($M . 'namespace { echo M\k(), "\\n"; var_dump(define("M\\\\K", 2)); echo M\k(); }'), "\n";
echo sub('namespace M { const K = 2; } ' . $M . 'namespace { echo M\k(); }'), "\n";
echo sub('define("M\\\\K", 2); eval("module M { internal const K = 1; }"); echo "LEAK";'), "\n";
echo sub($M . 'namespace { define("M\\\\Other", 2); echo \M\Other, M\k(), \M\L; }'), "\n";
echo sub('module M { #[Deprecated] public const A = 3; } namespace { echo @\M\A; }'), "\n";
?>
--EXPECT--
WARNING: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member / bool(false) / 1
WARNING: Cannot declare "M\L": module "M" claims it, and this declaration is not a module member / bool(false) / 1
WARNING: Cannot declare "M\L": module "M" claims it, and this declaration is not a module member / 1
1 / WARNING: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member / bool(false) / 1
WARNING: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member / 1
FATAL: Claimed symbol "M\K" exists, but is not a module member
211
3
