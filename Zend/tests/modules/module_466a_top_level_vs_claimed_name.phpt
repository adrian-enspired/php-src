--TEST--
Modules: a top-level module may not take a name its namespace's module claims (claim loaded first)
--FILE--
<?php
$dir = __DIR__ . '/claimclash_a';
@mkdir($dir);
file_put_contents("$dir/vendor.php", "<?php\nmodule Vendor {\n    internal module Shop;\n    public class Tool {}\n}\n");
file_put_contents("$dir/shop.php", "<?php\nnamespace Vendor;\nmodule Shop {\n    public class C {}\n}\n");
file_put_contents("$dir/other.php", "<?php\nnamespace Vendor;\nmodule Other {\n    public class D {}\n}\n");

require "$dir/vendor.php";
require "$dir/other.php";
echo get_class(new Vendor\Other\D), "\n"; // unclaimed name: a top-level module in namespace Vendor
require "$dir/shop.php";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/claimclash_a';
@array_map('unlink', glob("$dir/*.php"));
@rmdir($dir);
?>
--EXPECTF--
Vendor\Other\D

Fatal error: Cannot declare module "Vendor\Shop": module "Vendor" claims that name as its member in %sshop.php on line %d
