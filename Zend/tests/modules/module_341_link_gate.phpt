--TEST--
Modules: extends/implements of an internal type from outside is a catchable Error; members link against siblings however they are linked
--FILE--
<?php
module M {
    internal class B {}
    internal interface II {}
    internal module N { class P {} interface Q {} }
    class Pub {}
}
foreach ([
    'class X1 extends M\B {}',
    'class X2 implements M\II {}',
    'class X3 extends M\N\P {}',
    'class X4 implements M\N\Q {}',
    'interface X5 extends M\II {}',
    'class X6 extends M\Pub {}',
] as $code) {
    try { eval($code); echo "$code: declared\n"; }
    catch (Error $e) { echo "$code: ", $e->getMessage(), "\n"; }
}

// Member files whose classes are linked at runtime (the parent or interface is autoloaded
// while linking, or declared later in the file): the accessor is the member class.
$dir = __DIR__ . '/mod341';
@mkdir($dir);
file_put_contents("$dir/L.php", "<?php\nmodule L { public C; public D; }\n");
file_put_contents("$dir/II.php", "<?php\nmodule L;\ninterface II {}\n");
file_put_contents("$dir/Base.php", "<?php\nmodule L;\nclass Base {}\n");
file_put_contents("$dir/C.php", "<?php\nmodule L;\nclass C extends Base implements II {}\n");
file_put_contents("$dir/D.php", "<?php\nmodule L;\nclass D extends Later {}\nclass Later {}\n");
spl_autoload_register(function ($c) use ($dir) {
    $f = "$dir/" . basename(str_replace('\\', '/', $c)) . '.php';
    if (is_file($f)) require $f;
});
$c = new L\C;
echo get_parent_class($c), ' ', implode(',', class_implements($c)), "\n";
echo get_parent_class(new L\D), "\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod341';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
class X1 extends M\B {}: Cannot access internal module member "M\B" from outside its module
class X2 implements M\II {}: Cannot access internal module member "M\II" from outside its module
class X3 extends M\N\P {}: Cannot access "M\N\P": module "M\N" is internal to its parent module
class X4 implements M\N\Q {}: Cannot access "M\N\Q": module "M\N" is internal to its parent module
interface X5 extends M\II {}: Cannot access internal module member "M\II" from outside its module
class X6 extends M\Pub {}: declared
L\Base L\II
L\Later
