--TEST--
Modules: an included file runs as the code that includes it, in a module function as in a method
--DESCRIPTION--
A file included from module code is not a member, but its code runs in the including function's
scope, as it does for private access in a method. So it reaches the module's internal classes,
functions, constants and properties from a method, a module function, and a closure, and through
a nested include. A class it declares is an
ordinary class, not a member. Included from outside the module, the same file is denied.
--FILE--
<?php
namespace {
    $dir = __DIR__ . '/mod487_tmp';
    @mkdir($dir);
    file_put_contents("$dir/make.php", "<?php\nreturn new M\\Secret();\n");
    file_put_contents("$dir/outer.php", "<?php\nreturn require __DIR__ . '/make.php';\n");
    file_put_contents("$dir/use.php", "<?php\nreturn M\\hidden() . ' ' . M\\K . ' ' . (new M\\Secret)->p;\n");
    file_put_contents("$dir/decl.php", "<?php\nnamespace M;\nclass Plain {}\n");
}

module M {
    internal class Secret { internal string $p = 'property'; }
    internal function hidden() { return 'function'; }
    internal const K = 'constant';
    public class Api {
        public static function method(string $f) { return require $f; }
    }
    function run(string $f) { return require $f; }
    function closure(string $f) { return (function () use ($f) { return require $f; })(); }
}

namespace {
    $cases = [
        'method'         => fn() => M\Api::method("$dir/make.php"),
        'function'       => fn() => M\run("$dir/make.php"),
        'closure'        => fn() => M\closure("$dir/make.php"),
        'nested include' => fn() => M\run("$dir/outer.php"),
        'outside'        => fn() => require "$dir/make.php",
    ];
    foreach ($cases as $name => $case) {
        try {
            $object = $case();
            echo "$name: ", get_class($object), "\n";
        } catch (Error $e) {
            echo "$name: ", $e->getMessage(), "\n";
        }
    }

    echo "members: ", M\run("$dir/use.php"), "\n";
    try {
        require "$dir/use.php";
    } catch (Error $e) {
        echo "members outside: ", $e->getMessage(), "\n";
    }

    M\run("$dir/decl.php");
    $r = new ReflectionClass('M\Plain');
    var_dump($r->getModule(), $r->isModuleInternal());
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod487_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
method: M\Secret
function: M\Secret
closure: M\Secret
nested include: M\Secret
outside: Cannot access internal module member "M\Secret" from outside its module
members: function constant property
members outside: Cannot call internal module function M\hidden() from outside its module
NULL
bool(false)
