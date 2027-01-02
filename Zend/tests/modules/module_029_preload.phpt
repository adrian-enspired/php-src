--TEST--
Modules: a preloaded module enforces internal per request (CE-resident, registry-free)
--EXTENSIONS--
opcache
--INI--
opcache.enable_cli=1
opcache.preload={PWD}/module_029_preload.inc
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
try { new ReflectionModule("Vendor\\App"); echo "present\n"; } catch (ReflectionException) { echo "absent\n"; }
echo (new Vendor\App\Service())->ok(), "\n";
echo (new ReflectionModule("Vendor\\App"))->getName(), "\n";
echo Vendor\App\OPEN, "\n";

$c = "Vendor\\App\\Secret";
try { new $c(); echo "LEAK class\n"; } catch (\Throwable $e) { echo "blocked class: ", $e->getMessage(), "\n"; }
try { echo Vendor\App\HIDDEN; echo "LEAK const\n"; } catch (\Throwable $e) { echo "blocked const: ", $e->getMessage(), "\n"; }
?>
--EXPECT--
present
svc
Vendor\App
1
blocked class: Cannot access internal module member "Vendor\App\Secret" from outside its module
blocked const: Cannot access internal module constant Vendor\App\HIDDEN from outside its module
