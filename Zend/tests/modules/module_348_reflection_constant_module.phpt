--TEST--
Modules: ReflectionConstant::isModuleInternal() and getModule() - inline, member-file, cold, nested and member-name constants
--FILE--
<?php
$dir = __DIR__ . '/mod348_tmp';
@mkdir($dir);

file_put_contents($dir . '/manifest.php', <<<'PHP'
<?php
module Cfg {
    public const RATE;
    public const Sub\J as L;
    public const INLINE = 1;
    internal const HIDDEN = 2;
    internal module Inner { public const DEEP = 3; }
}
PHP);

file_put_contents($dir . '/consts.php', <<<'PHP'
<?php
module Cfg;
const RATE = 0.15;      // claimed public
const SECRET = "s";     // unclaimed -> internal
PHP);
file_put_contents($dir . '/sub.php', <<<'PHP'
<?php
module Cfg;
namespace module::Sub;
const J = "j";          // claimed public, member name Cfg\L
PHP);

spl_autoload_register(function ($n) use ($dir) {
    if (strcasecmp($n, 'Cfg') === 0) { require $dir . '/manifest.php'; }
});
require $dir . '/consts.php';
require $dir . '/sub.php';

file_put_contents($dir . '/plain.php', "<?php\nnamespace Cfg;\nconst NOT_A_MEMBER = 5;\n");
require $dir . '/plain.php';
const PLAIN = 0;

foreach (['Cfg\RATE', 'Cfg\SECRET', 'Cfg\Sub\J', 'Cfg\L', 'Cfg\INLINE', 'Cfg\HIDDEN',
          'Cfg\Inner\DEEP', 'Cfg\NOT_A_MEMBER', 'PLAIN', 'E_ALL'] as $n) {
    $r = new ReflectionConstant($n);
    printf("%-17s %-5s %s\n", $n, var_export($r->isModuleInternal(), true),
        $r->getModule()?->getName() ?? 'NULL');
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod348_tmp';
@unlink($dir . '/manifest.php');
@unlink($dir . '/consts.php');
@unlink($dir . '/sub.php');
@unlink($dir . '/plain.php');
@rmdir($dir);
?>
--EXPECT--
Cfg\RATE          false Cfg
Cfg\SECRET        true  Cfg
Cfg\Sub\J         false Cfg
Cfg\L             false Cfg
Cfg\INLINE        false Cfg
Cfg\HIDDEN        true  Cfg
Cfg\Inner\DEEP    false Cfg\Inner
Cfg\NOT_A_MEMBER  false NULL
PLAIN             false NULL
E_ALL             false NULL
