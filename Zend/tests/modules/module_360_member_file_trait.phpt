--TEST--
Modules: a member file's trait is gated, and held to the public-trait rule, by its claim
--FILE--
<?php
$dir = __DIR__ . '/mod360_tmp';
@mkdir($dir);
file_put_contents($dir . '/manifest.php', "<?php\nmodule Tr { internal Hidden; public Open; public Leaky; }\n");
file_put_contents($dir . '/member.php', <<<'PHP'
<?php
module Tr;
trait Hidden { public function h() { return "h"; } }
trait Open { public function o() { return "o"; } }
trait Leaky { internal function secret() { return "s"; } }
PHP);
require $dir . '/manifest.php';
require $dir . '/member.php';

class UsesOpen { use Tr\Open; }
echo (new UsesOpen)->o(), "\n";

try {
    eval('class UsesHidden { use Tr\Hidden; }');
    echo "Hidden: used\n";
} catch (\Error $e) { echo $e->getMessage(), "\n"; }

try {
    eval('class UsesLeaky { use Tr\Leaky; }');
    echo "Leaky: used\n";
} catch (\Error $e) { echo $e->getMessage(), "\n"; }
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod360_tmp';
@unlink($dir . '/manifest.php');
@unlink($dir . '/member.php');
@rmdir($dir);
?>
--EXPECT--
o
Cannot access internal module member "Tr\Hidden" from outside its module
Trait Tr\Leaky declares an internal method Tr\Leaky::secret() but is not itself internal; a trait with internal members must be declared `internal` so it can only be used within its own module
