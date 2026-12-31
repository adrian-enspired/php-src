--TEST--
Modules: a claimed constant name belongs to whichever is declared first, the claim or the constant
--DESCRIPTION--
As for class-likes and functions, including constants claimed under a sub-namespace and constants
defined with define(). Preloading does not keep a plain constant, so a constant declared first is
not preloaded. Every case runs under the VM, opcache, file cache (cold and warm) and preload,
which must agree.
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
if (!function_exists('opcache_get_status')) die('skip requires opcache');
?>
--FILE--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
$base = __DIR__ . '/m469_tmp';

$m = "module M {\n    public const K;\n    internal const Sub\\J;\n    public const Sub\\Q as L;\n}";

claims_both($base, 'direct', ['m' => $m, 'p' => "namespace M;\nconst K = 1;"], 'm', 'p', '', false);
claims_both($base, 'subns', ['m' => $m, 'p' => "namespace M\\Sub;\nconst J = 1;"], 'm', 'p', '', false);
claims_both($base, 'member-name', ['m' => $m, 'p' => "namespace M;\nconst L = 1;"], 'm', 'p', '', false);
claims_both($base, 'define', ['m' => $m, 'p' => "define('M\\Sub\\J', 1);"], 'm', 'p', '', false);
claims_both($base, 'inline', ['m' => 'module M { public const K = 1; }', 'p' => "namespace M;\nconst K = 2;"], 'm', 'p', '', false);
/* Constant names are case-sensitive: another case is another constant */
claims_case($base, 'case', ['m' => $m, 'p' => "namespace M\\Sub;\nconst j = 'other';"], ['m', 'p'], 'echo M\Sub\j, "\n";');
?>
--CLEAN--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
claims_rrmdir(__DIR__ . '/m469_tmp');
?>
--EXPECT--
direct/claim-first: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member
direct/other-first: Claimed symbol "M\K" exists, but is not a module member
subns/claim-first: Cannot declare "M\Sub\J": module "M" claims it, and this declaration is not a module member
subns/other-first: Claimed symbol "M\Sub\J" exists, but is not a module member
member-name/claim-first: Cannot declare "M\L": module "M" claims it, and this declaration is not a module member
member-name/other-first: Claimed symbol "M\L" exists, but is not a module member
define/claim-first: Cannot declare "M\Sub\J": module "M" claims it, and this declaration is not a module member
define/other-first: Claimed symbol "M\Sub\J" exists, but is not a module member
inline/claim-first: Cannot declare "M\K": module "M" claims it, and this declaration is not a module member
inline/other-first: Claimed symbol "M\K" exists, but is not a module member
case: other / ok
