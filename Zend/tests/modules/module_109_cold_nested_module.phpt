--TEST--
Modules: a nested module compiled before its parent gets its visibility once the parent loads
--DESCRIPTION--
When a nested module (Outer\Inner) is compiled COLD — before its parent Outer's definition loads,
which `module Outer;` then autoloads —
the nested module's visibility (from Outer's `internal Inner;` claim) is unknowable, so it is
stamped UNKNOWN instead of defaulting to public. Once Outer loads, the access gate's ancestor walk
resolves the nested module's internal-ness from Outer's registry: a public member of an internal
nested module is hidden from outside the parent. Without this the cold nested module would default to public and
leak the member.
--FILE--
<?php
$dir = __DIR__ . '/mod109';
@mkdir($dir);

file_put_contents("$dir/inner.php", <<<'PHP'
<?php
module Outer;
module Inner {
    public class Widget { public function w(): string { return "widget"; } }
}
PHP);

file_put_contents("$dir/outer.php", <<<'PHP'
<?php
module Outer {
    public class Pub {}
    internal Inner;   // Inner is internal to Outer
}
PHP);

spl_autoload_register(function ($c) use ($dir) { if ($c === 'Outer') require "$dir/outer.php"; });
require "$dir/inner.php";

try { new Outer\Inner\Widget(); echo "LEAK\n"; } catch (\Error $e) { echo "gated: ", $e->getMessage(), "\n"; }
echo (new Outer\Pub()) instanceof Outer\Pub ? "pub-ok\n" : "x\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod109';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
gated: Cannot access "Outer\Inner\Widget": module "Outer\Inner" is internal to its parent module
pub-ok
