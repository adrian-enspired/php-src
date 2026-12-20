--TEST--
Modules: a claimed name belongs to whichever module claims or declares it first
--DESCRIPTION--
A module may not claim a name another module already claims, nor declare a module with a name another
module claims; the module whose claim or declaration comes first wins. Every case runs under the VM,
opcache, file cache (cold and warm) and preload, which must agree.
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
if (!function_exists('opcache_get_status')) die('skip requires opcache');
?>
--FILE--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
$base = __DIR__ . '/m470_tmp';

$m = 'module M { internal Shop\X; public C; }';

/* A top-level module in M's namespace whose inline member takes a name M claims */
claims_both($base, 'top-level-member', ['m' => $m, 'p' => "namespace M;\nmodule Shop { public class X {} }"], 'm', 'p');
/* Its member file */
claims_both($base, 'top-level-member-file',
    ['m' => $m, 'p' => "namespace M;\nmodule Shop { public X; }"], 'm', 'p');
/* A module nested in M claims a name M claims too. Only in this order: a nested definition's
 * `module M;` loads M first */
claims_case($base, 'nested-member',
    ['m' => 'module M { internal Shop\X; public module Shop; }', 'p' => "module M;\nmodule Shop { public X; }"], ['m', 'p']);
/* A top-level module named like a class M claims */
claims_both($base, 'module-name', ['m' => $m, 'p' => "namespace M;\nmodule C { public class Y {} }"], 'm', 'p');
?>
--CLEAN--
<?php
require __DIR__ . '/module_claims_first_wins.inc';
claims_rrmdir(__DIR__ . '/m470_tmp');
?>
--EXPECT--
top-level-member/claim-first: Module "M\Shop" cannot claim "M\Shop\X": module "M" claims it
top-level-member/other-first: Module "M" cannot claim "M\Shop\X": module "M\Shop" claims it
top-level-member-file/claim-first: Module "M\Shop" cannot claim "M\Shop\X": module "M" claims it
top-level-member-file/other-first: Module "M" cannot claim "M\Shop\X": module "M\Shop" claims it
nested-member: Module "M\Shop" cannot claim "M\Shop\X": module "M" claims it
module-name/claim-first: Cannot declare module "M\C": module "M" claims that name as its member
module-name/other-first: Module "M" cannot claim "M\C": a top-level module with that name already exists
