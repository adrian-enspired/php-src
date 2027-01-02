--TEST--
Modules: ReflectionModule::getFileName(), getStartLine() and getEndLine() locate the definition
--DESCRIPTION--
The end line is the module's closing brace, as for a class, whatever its last member is. A nested
module defined in a member file is located in that file; a membership declaration ("module M;")
does not move its module's location.
--FILE--
<?php
namespace {
    $dir = __DIR__ . '/mod493_tmp';
    @mkdir($dir);
    file_put_contents("$dir/member.php", "<?php\nmodule M;\n\nmodule Split {\n    public class C {}\n}\n");

    #[Attribute(Attribute::TARGET_MODULE)]
    class Tag {}
}

#[Tag]
module M {
    public class C {}

    public module N {
    }

    const K = 1;
}

namespace {
    require "$dir/member.php";
    foreach (['M', 'M\N', 'M\Split'] as $name) {
        $r = new ReflectionModule($name);
        echo $name, ": ", basename($r->getFileName()), " ", $r->getStartLine(), "-", $r->getEndLine(), "\n";
    }
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod493_tmp';
@unlink("$dir/member.php");
@rmdir($dir);
?>
--EXPECT--
M: module_493_reflection_module_location.php 12-19
M\N: module_493_reflection_module_location.php 15-16
M\Split: member.php 4-6
