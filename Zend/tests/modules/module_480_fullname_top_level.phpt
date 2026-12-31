--TEST--
Modules: module file top level (module blocks named in full, namespace blocks, require, shims, same-name blocks)
--DESCRIPTION--
A module file holds any number of `module N\M {}` and `namespace … {}` blocks, in any order. Free
code goes in namespace blocks, which are outside every module: a namespace block named like a
module declares non-members. A non-member whose name a module claims is the usual collision error.
--FILE--
<?php
namespace V\Shim {
    function before() { return 'block before the module'; }
}

module V\M {
    public class C { public function who() { return 'V\M\C'; } }
}

namespace V\M {
    class Plain {}                      // a same-name namespace block: not a member
    function helper() { return 'helper'; }
}

module V\Other { public class D {} }

namespace {
    $dir = __DIR__ . '/m480_tmp';
    @mkdir($dir);
    file_put_contents("$dir/functions.php", "<?php\nnamespace V;\nfunction loaded() { return 'loaded'; }\n");
    echo V\Shim\before(), "\n";
    require "$dir/functions.php";       // the require workaround
    class_alias('V\M\C', 'LegacyC');     // a class_alias shim

    echo (new LegacyC)->who(), ' ', V\loaded(), ' ', V\M\helper(), "\n";
    var_dump(new V\Other\D instanceof V\Other\D);

    $r = new ReflectionModule('V\M');
    var_dump($r->getMemberClasses());
    var_dump((new ReflectionClass('V\M\Plain'))->getModule());

    file_put_contents("$dir/collide.php", "<?php\nmodule V\\Claims { public X; }\nnamespace V\\Claims { class X {} }\n");
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg("$dir/collide.php") . ' 2>&1');
    echo 'collision: ', preg_match('/Fatal error: (.*?) in \//', $out, $m) ? $m[1] : $out, "\n";
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m480_tmp';
@unlink("$dir/functions.php");
@unlink("$dir/collide.php");
@rmdir($dir);
?>
--EXPECT--
block before the module
V\M\C loaded helper
bool(true)
array(1) {
  [0]=>
  string(5) "V\M\C"
}
NULL
collision: Claimed symbol "V\Claims\X" exists, but is not a module member
