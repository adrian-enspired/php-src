--TEST--
Modules: a claimed class-like name belongs to whichever is declared first, the claim or the class
--DESCRIPTION--
Once a module claims a name, no other declaration may take it, even if the member file declaring
the claimed class never loads. A class declared before the module claims its name wins, and the
module's definition fails. Every case runs under the VM, opcache, file cache (cold and warm) and
preload, which must agree.
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
if (!function_exists('opcache_get_status')) die('skip requires opcache');
?>
--FILE--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
$base = __DIR__ . '/m467_tmp';

$m = 'module M { public C; internal Sub\D; public Ui\Button; }';
$mem = "module M;\nclass C {}\nnamespace module::Sub;\nclass D {}\nnamespace module::Ui;\nclass Button {}";

claims_both($base, 'direct', ['m' => $m, 'p' => "namespace M;\nclass C {}"], 'm', 'p');
claims_both($base, 'interface', ['m' => $m, 'p' => "namespace M;\ninterface C {}"], 'm', 'p');
claims_both($base, 'enum', ['m' => $m, 'p' => "namespace M;\nenum C {}"], 'm', 'p');
claims_both($base, 'subns', ['m' => $m, 'p' => "namespace M\\Sub;\nclass D {}"], 'm', 'p');
claims_both($base, 'member-name', ['m' => $m, 'p' => "namespace M;\nclass Button {}"], 'm', 'p');
claims_both($base, 'class_alias', ['m' => $m, 'p' => "class Foo {}\nclass_alias('Foo', 'M\\Sub\\D');"], 'm', 'p');
claims_both($base, 'inline', ['m' => 'module M { public class C {} }', 'p' => "namespace M;\nclass C {}"], 'm', 'p');

/* An alias of a claimed name must be the member name the claim gives that class: neither another
 * member nor a module's backing class may take it */
claims_case($base, 'class_alias-member', ['m' => $m, 'mem' => "module M;\nclass C {}", 'p' => "class_alias('M\\C', 'M\\Button');"],
    ['m', 'mem', 'p']);
claims_both($base, 'class_alias-module', ['m' => $m, 'p' => "module X\\Y { public class Z {} }\nnamespace { class_alias('X\\Y', 'M\\Sub\\D'); }"], 'm', 'p');

/* The member file loading afterwards is still a redeclaration of the winner */
claims_case($base, 'claim-other-member', ['m' => $m, 'p' => "namespace M;\nclass C {}", 'mem' => $mem], ['m', 'p', 'mem']);

/* A definition only compiled (not run) claims nothing yet, whether or not the cache had it. Not
 * preloaded: compiling it while preloading preloads it, and a preloaded module is declared. */
claims_case($base, 'compiled-only', ['m' => $m, 'c' => "if (ini_get('opcache.enable_cli')) opcache_compile_file(__DIR__ . '/m.php');",
    'p' => "namespace M;\nclass C {}"], ['c', 'p', 'm'], '', false);

/* The claim stands after the module's other code ran: the member file is never loaded */
claims_case($base, 'claim-unloaded-use', ['m' => $m, 'p' => "namespace M;\nclass C {}"], ['m'],
    "require __DIR__ . '/p.php';");
?>
--CLEAN--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
claims_rrmdir(__DIR__ . '/m467_tmp');
?>
--EXPECT--
direct/claim-first: Cannot declare "M\C": module "M" claims it, and this declaration is not a module member
direct/other-first: Claimed symbol "M\C" exists, but is not a module member
interface/claim-first: Cannot declare "M\C": module "M" claims it, and this declaration is not a module member
interface/other-first: Claimed symbol "M\C" exists, but is not a module member
enum/claim-first: Cannot declare "M\C": module "M" claims it, and this declaration is not a module member
enum/other-first: Claimed symbol "M\C" exists, but is not a module member
subns/claim-first: Cannot declare "M\Sub\D": module "M" claims it, and this declaration is not a module member
subns/other-first: Claimed symbol "M\Sub\D" exists, but is not a module member
member-name/claim-first: Cannot declare "M\Button": module "M" claims it, and this declaration is not a module member
member-name/other-first: Claimed symbol "M\Button" exists, but is not a module member
class_alias/claim-first: Cannot declare "M\Sub\D": module "M" claims it, and this declaration is not a module member
class_alias/other-first: Claimed symbol "M\Sub\D" exists, but is not a module member
inline/claim-first: Cannot declare "M\C": module "M" claims it, and this declaration is not a module member
inline/other-first: Claimed symbol "M\C" exists, but is not a module member
class_alias-member: Cannot declare "M\Button": module "M" claims it, and this declaration is not a module member
class_alias-module/claim-first: Cannot declare "M\Sub\D": module "M" claims it, and this declaration is not a module member
class_alias-module/other-first: Claimed symbol "M\Sub\D" exists, but is not a module member
claim-other-member: Cannot declare "M\C": module "M" claims it, and this declaration is not a module member
compiled-only: Claimed symbol "M\C" exists, but is not a module member
claim-unloaded-use: Cannot declare "M\C": module "M" claims it, and this declaration is not a module member
