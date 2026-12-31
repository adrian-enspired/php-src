--TEST--
Modules: qualified nested module names, inline and in member files
--DESCRIPTION--
A nested module block takes a name relative to its parent, which may be qualified: `module A\I {}`
inside `module O {}`, or in a member file of O (`module O; module A\I {}`), defines O\A\I with parent
O. Its claims are relative to it.
--FILE--
<?php
module O {
    public module A\I { public class C {} internal class H {} public function reach() { return new \O\Secret; } }
    internal class Secret {}
    public module B\J;
}

namespace {
    $dir = __DIR__ . '/m484_tmp';
    @mkdir($dir);
    file_put_contents("$dir/j.php", "<?php\nmodule O;\nmodule B\\J { public class D {} }\nmodule B\\K { public class E {} }\n");
    require "$dir/j.php";

    foreach (['O\A\I', 'O\B\J', 'O\B\K'] as $m) {
        $r = new ReflectionModule($m);
        echo $m, ' parent ', $r->getParentModule()->getName(), ' members ', implode(' ', $r->getMemberClasses()), "\n";
    }
    var_dump(new O\A\I\C, get_class(O\A\I\reach()), new O\B\J\D);
    try { new O\A\I\H; } catch (Error $e) { echo $e->getMessage(), "\n"; }
    try { new O\B\K\E; } catch (Error $e) { echo $e->getMessage(), "\n"; }
    var_dump(class_exists('O\I\C', false), class_exists('A\I\C', false));
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m484_tmp';
@unlink("$dir/j.php");
@rmdir($dir);
?>
--EXPECT--
O\A\I parent O members O\A\I\C
O\B\J parent O members O\B\J\D
O\B\K parent O members O\B\K\E
object(O\A\I\C)#2 (0) {
}
string(8) "O\Secret"
object(O\B\J\D)#3 (0) {
}
Cannot access internal module member "O\A\I\H" from outside its module
Cannot access "O\B\K\E": module "O\B\K" is internal to its parent module
bool(false)
bool(false)