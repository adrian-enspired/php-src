--TEST--
Modules: module constants' attributes behave as a plain constant's (built-in and userland)
--DESCRIPTION--
Each attribute set is applied to a plain constant, a member file's constant (also in a nested
namespace and under its `as` member name), and an inline module constant. Reflection, newInstance(),
isDeprecated() and the deprecation on fetch must all match the plain constant. Inline constants are
checked against the constant target, not the class constant one.
--FILE--
<?php
namespace A {
#[\Attribute(\Attribute::TARGET_CONSTANT)] class OnConst { function __construct(public $v = null) {} }
#[\Attribute(\Attribute::TARGET_CLASS_CONSTANT)] class OnClassConst {}
#[\Attribute] class Once {}
}
namespace {
$dir = __DIR__ . '/m476_tmp';
@mkdir($dir);
$sets = ['#[\Deprecated("d1")]', '#[\A\OnConst(5)]', '#[\A\OnClassConst]',
    '#[\DelayedTargetValidation] #[\Override]', '#[\A\Once] #[\A\Once]', '#[\Deprecated]'];
$plain = "<?php namespace P;\n"; $def = "<?php\nmodule M {\n"; $mem = "<?php module M;\n"; $sub = "namespace module::S;\n";
$inline = "<?php\nmodule N {\n";
foreach ($sets as $i => $a) {
    $k = 'K' . ($i + 1);
    $plain .= "$a const $k = 1;\n";
    $def .= "public const $k; public const S\\$k as J" . ($i + 1) . ";\n";
    $mem .= "$a const $k = 1;\n";
    $sub .= "$a const $k = 1;\n";
    $inline .= "$a public const $k = 1;\n";
}
file_put_contents("$dir/plain.php", $plain);
file_put_contents("$dir/def.php", "$def}\n");
file_put_contents("$dir/mem.php", $mem);
file_put_contents("$dir/sub.php", "<?php module M;\n" . $sub);
file_put_contents("$dir/inline.php", "$inline}\n");
foreach (['plain', 'def', 'mem', 'sub', 'inline'] as $f) require "$dir/$f.php";

set_error_handler(function ($n, $m) { echo "[E$n: $m]"; return true; });
function describe(string $n): string {
    ob_start();
    $r = new ReflectionConstant($n);
    echo "deprecated=", (int) $r->isDeprecated();
    foreach ($r->getAttributes() as $a) {
        echo " ", $a->getName(), json_encode($a->getArguments()), " target=", $a->getTarget(),
            " repeated=", (int) $a->isRepeated();
        try { $a->newInstance(); echo " new=ok"; } catch (Throwable $e) { echo " new=", $e->getMessage(); }
    }
    echo " fetch:";
    constant($n);
    return str_replace($n, '<name>', ob_get_clean());
}
foreach ($sets as $i => $a) {
    $k = 'K' . ($i + 1);
    $base = describe("P\\$k");
    echo "$a: $base\n";
    foreach (["M\\$k", "M\\S\\$k", "M\\J" . ($i + 1), "N\\$k"] as $n) {
        $d = describe($n);
        if ($d !== $base) echo "  $n differs: $d\n";
    }
}

// Compile-time checks match too
$php = escapeshellarg(PHP_BINARY) . ' -n -d display_errors=1';
foreach (['#[\Override]', '#[\Deprecated] #[\Deprecated]'] as $a) {
    file_put_contents("$dir/c1.php", "<?php namespace P2; $a const K = 1;");
    file_put_contents("$dir/c2.php", "<?php module N2 { $a public const K = 1; }");
    file_put_contents("$dir/c3.php", "<?php\nmodule M3 { public const K; }\n\nnamespace {\n    require __DIR__ . '/c3m.php';\n}\n");
    file_put_contents("$dir/c3m.php", "<?php module M3; $a const K = 1;");
    foreach (['c1', 'c2', 'c3'] as $f) {
        $out = shell_exec("$php " . escapeshellarg("$dir/$f.php") . ' 2>&1');
        preg_match('/Fatal error: (.*?) in /', $out, $m);
        echo "$f: ", $m[1] ?? trim($out), "\n";
    }
}
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m476_tmp';
foreach (['plain', 'def', 'mem', 'sub', 'inline', 'c1', 'c2', 'c3', 'c3m'] as $f) @unlink("$dir/$f.php");
@rmdir($dir);
?>
--EXPECT--
#[\Deprecated("d1")]: deprecated=1 Deprecated["d1"] target=64 repeated=0 new=ok fetch:[E16384: Constant <name> is deprecated, d1]
#[\A\OnConst(5)]: deprecated=0 A\OnConst[5] target=64 repeated=0 new=ok fetch:
#[\A\OnClassConst]: deprecated=0 A\OnClassConst[] target=64 repeated=0 new=Attribute "A\OnClassConst" cannot target constant (allowed targets: class constant) fetch:
#[\DelayedTargetValidation] #[\Override]: deprecated=0 DelayedTargetValidation[] target=64 repeated=0 new=ok Override[] target=64 repeated=0 new=Attribute "Override" cannot target constant (allowed targets: method, property, class constant) fetch:
#[\A\Once] #[\A\Once]: deprecated=0 A\Once[] target=64 repeated=1 new=Attribute "A\Once" must not be repeated A\Once[] target=64 repeated=1 new=Attribute "A\Once" must not be repeated fetch:
#[\Deprecated]: deprecated=1 Deprecated[] target=64 repeated=0 new=ok fetch:[E16384: Constant <name> is deprecated]
c1: Attribute "Override" cannot target constant (allowed targets: method, property, class constant)
c2: Attribute "Override" cannot target constant (allowed targets: method, property, class constant)
c3: Attribute "Override" cannot target constant (allowed targets: method, property, class constant)
c1: Attribute "Deprecated" must not be repeated
c2: Attribute "Deprecated" must not be repeated
c3: Attribute "Deprecated" must not be repeated
