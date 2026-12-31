--TEST--
Modules: a member file's classes and functions are declared once its module is loaded, all at once
--DESCRIPTION--
A member file's `module M;` loads the module's definition first; only then are the file's classes
and functions declared, together. So the module's claims are always in place first: a member that
repeats one of the definition's own members is a redeclaration of the definition's, whatever the
load order. Nothing of a member file is declared if its module fails to load, so an exception
from the autoloader can be caught, and the file required again. Every case runs under the VM,
opcache, file cache (cold and warm) and preload, which must agree.
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
if (!function_exists('opcache_get_status')) die('skip requires opcache');
?>
--FILE--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
$base = __DIR__ . '/m472_tmp';

$m = "module M {\n    public C;\n    public Ui\\Button;\n    public function f;\n    public function Sub\\g as h;\n"
   . "    public const K;\n    public const Sub\\Q as L;\n}";
/* One member file per namespace: a member file's `namespace` follows its `module M;` */
$mems = ['mem' => "module M;\nclass C {}\nfunction f() { return 'f'; }\nconst K = 'K';",
    'ui' => "module M;\nnamespace module::Ui;\nclass Button {}",
    'sub' => "module M;\nnamespace module::Sub;\nfunction g() { return 'g'; }\nconst Q = 'Q';"];
$reqMems = "require __DIR__ . '/mem.php';\nrequire __DIR__ . '/ui.php';\nrequire __DIR__ . '/sub.php';";
$use = 'echo get_class(new M\C), " ", get_class(new M\Button), " ", M\f(), M\h(), M\K, M\L, "\n";';
$loader = fn(string $before) => "spl_autoload_register(function (\$c) {\n"
    . "    if (\$c === 'M') { $before require __DIR__ . '/m.php'; }\n});\n";

/* Not declared while the module loads: the member file's code waits for it */
$probe = 'echo "while loading:";'
    . ' foreach (["M\\\\C", "M\\\\Button"] as $n) echo " ", var_export(class_exists($n, false), true);'
    . ' foreach (["M\\\\f", "M\\\\h"] as $n) echo " ", var_export(function_exists($n), true);'
    . ' foreach (["M\\\\K", "M\\\\L"] as $n) echo " ", var_export(defined($n), true);'
    . ' echo "\n";';
claims_case($base, 'not-before-module', ['m' => $m,
    'boot' => $loader($probe) . $reqMems] + $mems, ['boot'], $use);

/* Declared together, in dependency order: a class may come before its parent */
claims_case($base, 'child-before-parent', ['m' => "module M { public B; internal A; }",
    'mem' => "module M;\nclass B extends A {}\nclass A {}"], ['m', 'mem'], 'echo get_parent_class(new M\B), "\n";');
claims_case($base, 'child-before-parent-autoload', ['m' => "module M { public B; internal A; }",
    'mem' => "module M;\nclass B extends A {}\nclass A {}",
    'boot' => $loader('') . "require __DIR__ . '/mem.php';"], ['boot'], 'echo get_parent_class(new M\B), "\n";');

/* A definition's inline function is declared when the definition runs, before its other code */
claims_case($base, 'inline-function-early', ['m' => "namespace { echo M\\f(), \"\\n\"; }\nmodule M { public function f() { return 'f'; } }"],
    ['m']);

/* A member repeating one of the definition's own members: the definition's is declared first, in
 * every load order */
$inline = "module M {\n    public class C {}\n    public function f() { return 'f'; }\n}";
$dupc = "module M;\nclass C {}";
$dupf = "module M;\nfunction f() {}";
claims_case($base, 'dup-class-module-first', ['m' => $inline, 'mem' => $dupc], ['m', 'mem']);
claims_case($base, 'dup-class-module-used-first', ['m' => $inline, 'u' => "new M\\C;", 'mem' => $dupc],
    ['m', 'u', 'mem']);
claims_case($base, 'dup-class-autoload', ['m' => $inline, 'mem' => $dupc,
    'boot' => $loader('') . "require __DIR__ . '/mem.php';"], ['boot']);
claims_case($base, 'dup-function-module-first', ['m' => $inline, 'mem' => $dupf], ['m', 'mem']);
claims_case($base, 'dup-function-autoload', ['m' => $inline, 'mem' => $dupf,
    'boot' => $loader('') . "require __DIR__ . '/mem.php';"], ['boot']);

/* The module failed to load: nothing of the member file exists, and it can be required again */
$throw = "\$fail = true;\nspl_autoload_register(function (\$c) use (&\$fail) {\n"
    . "    if (\$c !== 'M') return;\n"
    . "    if (\$fail) throw new RuntimeException(\"loader failed for \$c\");\n"
    . "    require __DIR__ . '/m.php';\n});\n"
    . "try { require __DIR__ . '/mem.php'; } catch (RuntimeException \$e) { echo 'caught: ', \$e->getMessage(), \"\\n\"; }\n"
    . "var_dump(class_exists('M\\\\C', false), function_exists('M\\\\f'));\n"
    . "\$fail = false;\n" . $reqMems;
claims_case($base, 'module-load-throws', ['m' => $m, 'boot' => $throw] + $mems, ['boot'], $use);

/* No module to load: an Error, and nothing of the member file exists */
$missing = "try { require __DIR__ . '/mem.php'; } catch (Error \$e) { echo 'caught: ', \$e->getMessage(), \"\\n\"; }\n"
    . "var_dump(class_exists('M\\\\C', false), function_exists('M\\\\f'));\n"
    . "require __DIR__ . '/m.php';\n" . $reqMems;
claims_case($base, 'module-not-found', ['m' => $m, 'boot' => $missing] + $mems, ['boot'], $use);
?>
--CLEAN--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
claims_rrmdir(__DIR__ . '/m472_tmp');
?>
--EXPECT--
not-before-module: while loading: false false false false false false / M\C M\Ui\Button fgKQ / ok
child-before-parent: M\A / ok
child-before-parent-autoload: M\A / ok
inline-function-early: f / ok
dup-class-module-first: Cannot redeclare class M\C (previously declared in m.php)
dup-class-module-used-first: Cannot redeclare class M\C (previously declared in m.php)
dup-class-autoload: Cannot redeclare class M\C (previously declared in m.php)
dup-function-module-first: Cannot redeclare function M\f() (previously declared in m.php)
dup-function-autoload: Cannot redeclare function M\f() (previously declared in m.php)
module-load-throws: caught: loader failed for M / bool(false) / bool(false) / M\C M\Ui\Button fgKQ / ok
module-not-found: caught: Module "M" not found / bool(false) / bool(false) / M\C M\Ui\Button fgKQ / ok
