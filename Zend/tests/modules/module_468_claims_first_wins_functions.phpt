--TEST--
Modules: a claimed function name belongs to whichever is declared first, the claim or the function
--DESCRIPTION--
As for class-likes: once a module claims a function name, no other function may take it, even if the
member file declaring it never loads; a function declared before the claim wins and the module's
definition fails. The module's own code must never call a function its module does not own. Every
case runs under the VM, opcache, file cache (cold and warm) and preload, which must agree.
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
if (!function_exists('opcache_get_status')) die('skip requires opcache');
?>
--FILE--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
$base = __DIR__ . '/m468_tmp';

$m = "module M {\n    internal function f;\n    public function Sub\\g;\n    public function Sub\\k as h;\n"
   . "    public class R { static function go() { return f(); } }\n}";

claims_both($base, 'direct', ['m' => $m, 'p' => "namespace M;\nfunction f() { return 'impostor'; }"], 'm', 'p',
    'echo M\R::go(), "\n";');
claims_both($base, 'subns', ['m' => $m, 'p' => "namespace M\\Sub;\nfunction g() {}"], 'm', 'p');
claims_both($base, 'member-name', ['m' => $m, 'p' => "namespace M;\nfunction h() {}"], 'm', 'p');
claims_both($base, 'inline', ['m' => 'module M { public function f() {} }', 'p' => "namespace M;\nfunction f() {}"], 'm', 'p');
/* Declared inside a function body: bound at runtime, not at compile time */
claims_both($base, 'runtime', ['m' => $m, 'p' => "namespace M;\nif (true) { function f() {} }"], 'm', 'p');
/* The claim is case-insensitive, like function names */
claims_both($base, 'case', ['m' => $m, 'p' => "namespace m;\nfunction F() {}"], 'm', 'p');

/* A class and a function may share a name: claiming one does not claim the other */
claims_case($base, 'class-vs-function', ['m' => 'module M { public C; }', 'p' => "namespace M;\nfunction C() { return 'fn'; }"],
    ['m', 'p'], 'echo M\C(), "\n";');
?>
--CLEAN--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
claims_rrmdir(__DIR__ . '/m468_tmp');
?>
--EXPECT--
direct/claim-first: Cannot declare "M\f()": module "M" claims it, and this declaration is not a module member
direct/other-first: Claimed symbol "M\f()" exists, but is not a module member
subns/claim-first: Cannot declare "M\Sub\g()": module "M" claims it, and this declaration is not a module member
subns/other-first: Claimed symbol "M\Sub\g()" exists, but is not a module member
member-name/claim-first: Cannot declare "M\h()": module "M" claims it, and this declaration is not a module member
member-name/other-first: Claimed symbol "M\h()" exists, but is not a module member
inline/claim-first: Cannot declare "M\f()": module "M" claims it, and this declaration is not a module member
inline/other-first: Claimed symbol "M\f()" exists, but is not a module member
runtime/claim-first: Cannot declare "M\f()": module "M" claims it, and this declaration is not a module member
runtime/other-first: Claimed symbol "M\f()" exists, but is not a module member
case/claim-first: Cannot declare "m\F()": module "M" claims it, and this declaration is not a module member
case/other-first: Claimed symbol "m\F()" exists, but is not a module member
class-vs-function: fn / ok
