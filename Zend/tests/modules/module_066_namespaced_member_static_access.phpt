--TEST--
Modules (B): static-access chains reach a member by its canonical (tail) name; its namespace projects outward
--FILE--
<?php
$dir = __DIR__ . '/nsm_tmp';
@mkdir($dir);
@mkdir("$dir/Vendor");
@mkdir("$dir/Vendor/User");

file_put_contents("$dir/Vendor/User.php", "<?php\nnamespace Vendor;\nmodule User {\n    public Auth\\Checker;\n    internal Auth\\Secret;\n}\n");
file_put_contents("$dir/Vendor/User/Checker.php", "<?php\nmodule Vendor\\User;\nnamespace Auth;\nclass Checker { const OK = 'checker-ok'; public static int \$count = 41; public static function run(): string { return 'ran'; } }\n");
file_put_contents("$dir/Vendor/User/Secret.php", "<?php\nmodule Vendor\\User;\nnamespace Auth;\nclass Secret { const KEY = 'secret'; }\n");

spl_autoload_register(function ($name) use ($dir) {
    $f = "$dir/" . str_replace('\\', '/', $name) . '.php';
    if (is_file($f)) require $f;
});

echo Vendor\User::Checker::OK, "\n";
echo Vendor\User::Checker::run(), "\n";
echo Vendor\User::Checker::$count, "\n";
echo Vendor\User::Checker::class, "\n";
echo (new Vendor\User::Checker()) instanceof Vendor\User::Checker ? "instanceof-ok\n" : "no\n";

echo \Auth\Checker::OK, "\n";
var_dump((new Vendor\User::Checker()) instanceof \Auth\Checker);

echo Vendor\User::Secret::class, "\n";
try { echo Vendor\User::Secret::KEY; }
catch (\Error $e) { echo $e->getMessage(), "\n"; }
?>
--CLEAN--
<?php
$dir = __DIR__ . '/nsm_tmp';
@array_map('unlink', glob("$dir/Vendor/User/*.php"));
@array_map('unlink', glob("$dir/Vendor/*.php"));
@rmdir("$dir/Vendor/User"); @rmdir("$dir/Vendor"); @rmdir($dir);
?>
--EXPECT--
checker-ok
ran
41
Vendor\User::Checker
instanceof-ok
checker-ok
bool(true)
Vendor\User::Secret
Cannot access internal module member "Vendor\User::Secret" from outside its module
