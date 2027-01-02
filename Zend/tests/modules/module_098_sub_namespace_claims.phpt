--TEST--
Modules: sub-namespace claims — member names, `as` on a collision, internal gating
--DESCRIPTION--
A claim names a member by its module-relative sub-path ("public N\K;"). The member is named
X\Y\Z\N\K, and also reachable by its member name X\Y\Z\K (the last segment, or an `as` alias). Two members
with the same last segment in different sub-namespaces collide on the member name and
are disambiguated with `as`. Reflection reports the canonical; visibility comes from the claim.
--FILE--
<?php
$dir = __DIR__ . '/mod098';
@mkdir($dir);

file_put_contents("$dir/manifest.php", <<<'PHP'
<?php
module X\Y\Z {
    public N\K;          // name X\Y\Z\N\K, member name X\Y\Z\K
    public O\K as OK;    // same last segment K: member name X\Y\Z\OK
    internal N\Secret;   // internal, gated from outside
}
PHP);
file_put_contents("$dir/nk.php", "<?php\nmodule X\\Y\\Z;\nnamespace module::N;\nclass K { public function who(): string { return 'n-k'; } }\n");
file_put_contents("$dir/ok.php", "<?php\nmodule X\\Y\\Z;\nnamespace module::O;\nclass K { public function who(): string { return 'o-k'; } }\n");
file_put_contents("$dir/secret.php", "<?php\nmodule X\\Y\\Z;\nnamespace module::N;\nclass Secret {}\n");

require "$dir/manifest.php";
require "$dir/nk.php";
require "$dir/ok.php";
require "$dir/secret.php";

echo "-- N\\K reached by member name and name --\n";
echo (new X\Y\Z\K)->who(), "\n";
echo (new \X\Y\Z\N\K)->who(), "\n";
echo (new X\Y\Z\K)::class, "\n";
var_dump((new X\Y\Z\K) instanceof \X\Y\Z\N\K);

echo "-- O\\K given member name OK (resolves the collision) --\n";
echo (new X\Y\Z\OK)->who(), "\n";
echo (new \X\Y\Z\O\K)->who(), "\n";
echo (new X\Y\Z\OK)::class, "\n";

echo "-- internal member gated from outside --\n";
try { new \X\Y\Z\N\Secret(); echo "LEAK\n"; } catch (\Error $e) { echo "gated: ", $e->getMessage(), "\n"; }

echo "-- reflection: canonical visibility --\n";
$rm = new ReflectionModule('X\Y\Z');
echo $rm->getSymbolVisibility('X\Y\Z\N\K'), "\n";
echo $rm->getSymbolVisibility('X\Y\Z\N\Secret'), "\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod098';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
-- N\K reached by member name and name --
n-k
n-k
X\Y\Z\N\K
bool(true)
-- O\K given member name OK (resolves the collision) --
o-k
o-k
X\Y\Z\O\K
-- internal member gated from outside --
gated: Cannot access internal module member "X\Y\Z\N\Secret" from outside its module
-- reflection: canonical visibility --
public
internal
