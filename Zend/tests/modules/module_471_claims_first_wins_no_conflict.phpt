--TEST--
Modules: claims do not conflict with the module's own members, unclaimed names, or nested modules
--DESCRIPTION--
The claim checks must not reject a module's own members in either load order (a member file first
autoloads its module), names nobody claims, or a nested module the container claims. A member file
whose module's definition can't be loaded is fatal. An unclaimed member-file name is not claimed, so whichever
declaration comes first takes it, and the other is a plain redeclaration. Every case runs under the
VM, opcache, file cache (cold and warm) and preload, which must agree.
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
if (!function_exists('opcache_get_status')) die('skip requires opcache');
?>
--FILE--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
$base = __DIR__ . '/m471_tmp';

$m = "module M {\n    public C;\n    public Ui\\Button;\n    public function f;\n    public function Sub\\g as h;\n"
   . "    public const K;\n    public const Sub\\Q as L;\n}";
/* One member file per namespace: a member file's `namespace` follows its `module M;` */
$mems = ['mem' => "module M;\nclass C {}\nfunction f() { return 'f'; }\nconst K = 'K';",
    'ui' => "module M;\nnamespace module::Ui;\nclass Button {}",
    'sub' => "module M;\nnamespace module::Sub;\nfunction g() { return 'g'; }\nconst Q = 'Q';"];
$reqMems = "require __DIR__ . '/mem.php';\nrequire __DIR__ . '/ui.php';\nrequire __DIR__ . '/sub.php';";
$use = 'echo get_class(new M\C), " ", get_class(new M\Button), " ", M\f(), M\h(), M\K, M\L, "\n";';

claims_case($base, 'module-then-members', ['m' => $m] + $mems, ['m', 'mem', 'ui', 'sub'], $use);
/* A member file's directive autoloads its module's definition before the file's code runs */
$boot = "spl_autoload_register(function (\$c) { if (\$c === 'M') require __DIR__ . '/m.php'; });\n"
      . $reqMems;
claims_case($base, 'members-autoload-module', ['m' => $m, 'boot' => $boot] + $mems, ['boot'], $use);
/* Without an autoloader, the module's definition must be loaded first */
claims_case($base, 'members-without-module', ['m' => $m] + $mems, ['mem', 'm'], $use);
claims_case($base, 'inline', ['m' => "module M {\n    public class C {}\n    public function f() { return 'f'; }\n"
    . "    public const K = 'K';\n}"], ['m'], 'echo get_class(new M\C), " ", M\f(), M\K, "\n";');
claims_case($base, 'nested', ['m' => 'module M { public module Shop; }', 's' => "module M;\nmodule Shop { public class X {} }"],
    ['m', 's'], 'echo get_class(new M\Shop\X), "\n";');
claims_case($base, 'unclaimed-names', ['m' => $m, 'p' => "namespace M;\nclass Free {}\nfunction free() { return 'free'; }\n"
    . "const FREE = 'FREE';\nnamespace M\\Sub;\nclass Other {}"],
    ['m', 'p'], 'echo get_class(new M\Free), " ", M\free(), M\FREE, " ", get_class(new M\Sub\Other), "\n";');

$umem = "module M;\nclass H {}\nfunction u() {}\nconst U = 1;";
claims_case($base, 'unclaimed-member-class-first', ['m' => $m, 'mem' => $umem, 'p' => "namespace M;\nclass H {}"], ['m', 'mem', 'p']);
claims_case($base, 'unclaimed-other-class-first', ['m' => $m, 'mem' => $umem, 'p' => "namespace M;\nclass H {}"], ['m', 'p', 'mem']);
claims_case($base, 'unclaimed-member-function-first', ['m' => $m, 'mem' => $umem, 'p' => "namespace M;\nfunction u() {}"], ['m', 'mem', 'p']);
claims_case($base, 'unclaimed-other-function-first', ['m' => $m, 'mem' => $umem, 'p' => "namespace M;\nfunction u() {}"], ['m', 'p', 'mem']);
?>
--CLEAN--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
claims_rrmdir(__DIR__ . '/m471_tmp');
?>
--EXPECT--
module-then-members: M\C M\Ui\Button fgKQ / ok
members-autoload-module: M\C M\Ui\Button fgKQ / ok
members-without-module: Module "M" not found
inline: M\C fK / ok
nested: M\Shop\X / ok
unclaimed-names: M\Free freeFREE M\Sub\Other / ok
unclaimed-member-class-first: Cannot redeclare class M\H (previously declared in mem.php)
unclaimed-other-class-first: Cannot redeclare class M\H (previously declared in p.php)
unclaimed-member-function-first: Cannot redeclare function M\u() (previously declared in mem.php)
unclaimed-other-function-first: Cannot redeclare function M\u() (previously declared in p.php)
