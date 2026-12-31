--TEST--
Modules: a constant claim may give a member name (`as`), registered as a second constant
--FILE--
<?php
$dir = __DIR__ . '/m346_tmp';
@mkdir($dir);
file_put_contents("$dir/def.php", <<<'PHP'
<?php
module M {
    public const C as CC;
    internal const Sub\K as K2;
    public const Sub\J as JJ;
    public class R { static function k() { return [module::K2, \M\K2]; } }
}
PHP);
file_put_contents("$dir/mem.php", "<?php\nmodule M;\nconst C = 1;\n");
file_put_contents("$dir/sub.php", "<?php\nmodule M;\nnamespace module::Sub;\nconst K = 2;\nconst J = [3];\n");
spl_autoload_register(function ($c) use ($dir) { if ($c === 'M') require "$dir/def.php"; });
require "$dir/mem.php";
require "$dir/sub.php";

foreach (['M\C', 'M\CC', 'M\K2', 'M\Sub\J', 'M\JJ'] as $n) {
    try { $v = json_encode(constant($n)); echo "$n: $v\n"; }
    catch (Error $e) { echo "$n: ", $e->getMessage(), "\n"; }
}
echo 'literal: ', M\CC, "\n";
echo 'inside: ', json_encode(M\R::k()), "\n";
$r = new ReflectionModule('M');
echo 'getConstants: ', implode(',', array_keys($r->getConstants())), "\n";
echo 'CC: ', $r->getSymbolVisibility('CC'), ', K2: ', $r->getSymbolVisibility('K2'), "\n";

file_put_contents("$dir/n.php", "<?php\nmodule N { public const C as D; }\n\nnamespace {\n    define('N\\\\D', 9);\n    require __DIR__ . '/nm.php';\n    var_dump(N\\D);\n}\n");
file_put_contents("$dir/nm.php", "<?php\nmodule N;\nconst C = 1;\n");
$out = shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg("$dir/n.php") . ' 2>&1');
echo preg_replace('/\s*(?:Warning|Fatal error): (.*) in \/\S+ on line \d+\s*/', "$1\n", $out);
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m346_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
M\C: 1
M\CC: 1
M\K2: Cannot access internal module constant M\K2 from outside its module
M\Sub\J: [3]
M\JJ: [3]
literal: 1
inside: [2,2]
getConstants: C,Sub\K,Sub\J
CC: public, K2: internal
Cannot declare "N\D": module "N" claims it, and this declaration is not a module member
int(1)
