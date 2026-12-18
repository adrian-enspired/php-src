--TEST--
Modules: a module's constant may not be declared by anything but the module
--DESCRIPTION--
Inline module constants become namespaced constants on their first lookup. A constant of the same
name declared by anything else - before the module loads, or after - is an error, not a silent
replacement (which would also bypass the internal gate).
--FILE--
<?php
function sub(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'm372') . '.php';
    file_put_contents($f, "<?php\n" . $code);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    return preg_match('/Fatal error: (?:Uncaught Error: )?([^\n]*?)(?: in \/| in [A-Z]:)/', $out, $m) ? "FATAL: $m[1]" : trim($out);
}
$M = 'module M { internal const K = 1; public const L = 1; public function k() { return K; } } ';
echo sub($M . 'define("M\\\\K", 2); echo "LEAK";'), "\n";
echo sub($M . 'define("M\\\\L", 2); echo "LEAK";'), "\n";
echo sub($M . 'eval("namespace M; const L = 2;"); echo "LEAK";'), "\n";
echo sub($M . 'echo M\k(); define("M\\\\K", 2); echo "LEAK";'), "\n";
// (the module's claims are registered when its file starts running: before this `const`)
echo sub('namespace M { const K = 2; } namespace { module M { internal const K = 1; } echo "LEAK"; }'), "\n";
echo sub('define("M\\\\K", 2); eval("module M { internal const K = 1; }"); echo "LEAK";'), "\n";
// not claimed by M: fine
echo sub($M . 'define("M\\\\Other", 2); echo \M\Other, M\k(), \M\L;'), "\n";
// the module's own attributed constant
echo sub('module M { #[Deprecated] public const A = 3; } echo @\M\A;'), "\n";
?>
--EXPECT--
FATAL: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member
FATAL: Cannot declare "M\L": module "M" claims it, and this declaration is not a module member
FATAL: Cannot declare "M\L": module "M" claims it, and this declaration is not a module member
FATAL: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member
FATAL: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member
FATAL: Claimed symbol "M\K" exists, but is not a module member
211
3
