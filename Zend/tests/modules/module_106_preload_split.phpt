--TEST--
Modules: preloaded SPLIT member is reachable by its name and member name, and gated, registry-free
--EXTENSIONS--
opcache
--INI--
opcache.enable_cli=1
opcache.preload={PWD}/module_106_preload.inc
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
try { new ReflectionModule("Ven2\\Usr"); echo "present\n"; } catch (ReflectionException) { echo "absent\n"; }
echo (new Ven2\Usr\Api\Check())->t(), "\n";
echo (new Ven2\Usr\Check())->t(), "\n";
echo (new Ven2\Usr\Api\Check())::class, "\n";

$n = "Ven2\\Usr\\Api\\Tok";
try { new $n(); echo "LEAK\n"; } catch (\Throwable $e) { echo "gated: ", $e->getMessage(), "\n"; }
?>
--EXPECT--
present
chk
chk
Ven2\Usr\Api\Check
gated: Cannot access internal module member "Ven2\Usr\Api\Tok" from outside its module
