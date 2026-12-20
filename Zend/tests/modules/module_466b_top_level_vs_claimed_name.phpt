--TEST--
Modules: a module may not claim a name a top-level module already has (top-level loaded first)
--FILE--
<?php
$dir = __DIR__ . '/claimclash_b';
@mkdir($dir);
file_put_contents("$dir/vendor.php", "<?php\nmodule Vendor {\n    internal module Shop;\n    public class Tool {}\n}\n");
file_put_contents("$dir/shop.php", "<?php\nnamespace Vendor;\nmodule Shop {\n    public class C {}\n}\n");
file_put_contents("$dir/other.php", "<?php\nnamespace Vendor;\nmodule Other {\n    public class D {}\n}\n");

require "$dir/shop.php";
echo get_class(new Vendor\Shop\C), "\n";
require "$dir/vendor.php";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/claimclash_b';
@array_map('unlink', glob("$dir/*.php"));
@rmdir($dir);
?>
--EXPECTF--
Vendor\Shop\C

Fatal error: Module "Vendor" cannot claim "Vendor\Shop": a top-level module with that name already exists in %svendor.php on line %d
