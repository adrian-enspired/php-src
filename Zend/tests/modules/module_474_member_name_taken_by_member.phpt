--TEST--
Modules: a member name taken by another member of the same module is a redeclaration
--DESCRIPTION--
A claim's member name (here "Button", "bb" and "L") is the module's, so only the module's own members
can take it. An unclaimed member declaring it conflicts with the claimed member's member name like
any redeclaration, whichever file loads first: fatal for a class or function, a warning for a
constant (which keeps its first value).
--FILE--
<?php
$dir = __DIR__ . '/m474_tmp';
@mkdir($dir);
file_put_contents("$dir/def.php", "<?php\nmodule M { public Ui\\Button; public function Ui\\b as bb; public const Ui\\K as L; }\n");
$cases = [
    'class'    => ['class Button {}', "namespace module::Ui;\nclass Button {}"],
    'function' => ['function bb() {}', "namespace module::Ui;\nfunction b() {}"],
    'const'    => ['const L = 5;', "namespace module::Ui;\nconst K = 1;"],
];
foreach ($cases as $kind => [$unclaimed, $claimed]) {
    file_put_contents("$dir/a.php", "<?php\nmodule M;\n$unclaimed\n");
    file_put_contents("$dir/b.php", "<?php\nmodule M;\n$claimed\n");
    foreach (['a', 'b'] as $first) {
        $second = $first === 'a' ? 'b' : 'a';
        file_put_contents("$dir/run.php", "<?php\nrequire __DIR__ . '/def.php';\nrequire __DIR__ . '/$first.php';\n"
            . "require __DIR__ . '/$second.php';\n" . ($kind === 'const' ? "var_dump(M\\L);\n" : "echo \"ok\\n\";\n"));
        $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg("$dir/run.php") . ' 2>&1');
        $out = preg_replace('/(?:Fatal error|Warning): (.*?) in \/\S+ on line \d+/', '$1', $out);
        $out = preg_replace('/\(previously declared in \/\S*\/([^\/:]+):\d+\)/', '(previously declared in $1)', $out);
        $out = preg_replace('/\nStack trace:.*/s', '', trim($out));
        echo "$kind, $first first: ", preg_replace('/\n+/', ' / ', $out), "\n";
    }
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m474_tmp';
foreach (['def', 'a', 'b', 'run'] as $f) { @unlink("$dir/$f.php"); }
@rmdir($dir);
?>
--EXPECT--
class, a first: Cannot redeclare class M\Button (previously declared in a.php)
class, b first: Cannot redeclare class M\Ui\Button (previously declared in b.php)
function, a first: Cannot redeclare function M\bb() (previously declared in a.php)
function, b first: Cannot redeclare function M\bb() (previously declared in b.php)
const, a first: Constant M\L already defined, this will be an error in PHP 9 / int(5)
const, b first: Constant m\L already defined, this will be an error in PHP 9 / int(1)
