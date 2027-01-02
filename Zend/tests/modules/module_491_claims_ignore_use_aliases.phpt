--TEST--
Modules: a claim is relative to the module and ignores use aliases
--DESCRIPTION--
`use` only aliases names in code; a claim always names a member of the module. With Lib\Widget
imported as Widget and as Gadget, `Widget;` still claims M\Widget and `internal Gadget;` M\Gadget.
--FILE--
<?php
$dir = __DIR__ . '/mod491_tmp';
@mkdir($dir);
file_put_contents("$dir/def.php", <<<'PHP'
<?php
namespace Lib {
    class Widget {}
}

module M {
    use Lib\Widget;
    use Lib\Widget as Gadget;

    Widget;
    internal Gadget;
}
PHP);
file_put_contents("$dir/members.php", <<<'PHP'
<?php
module M;
class Widget {}
class Gadget {}
PHP);

require "$dir/def.php";
require "$dir/members.php";

$r = new ReflectionModule('M');
var_dump($r->getSymbolVisibility('Widget'), $r->getSymbolVisibility('Gadget'));
var_dump($r->hasMember('Lib\Widget'));
echo get_class(new M\Widget), "\n";
try { new M\Gadget; } catch (Error $e) { echo $e->getMessage(), "\n"; }
echo get_class(new Lib\Widget), "\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod491_tmp';
@array_map('unlink', glob("$dir/*"));
@rmdir($dir);
?>
--EXPECT--
string(6) "public"
string(8) "internal"
bool(false)
M\Widget
Cannot access internal module member "M\Gadget" from outside its module
Lib\Widget
