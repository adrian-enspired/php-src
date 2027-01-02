--TEST--
Module functions: reserved shapes, attribute limits, unfulfilled claims, resolution fallbacks
--FILE--
<?php
namespace {
    function lint(string $code): string {
        $f = tempnam(sys_get_temp_dir(), 'mfe'); @unlink($f); $f .= '.php';
        file_put_contents($f, "<?php\n" . $code);
        $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
        @unlink($f);
        return $out;
    }

    echo str_contains(
        lint("module M { public static function f(): int { return 1; } }\n"),
        'unexpected token "static"') ? "reject ok: static function\n" : "FAIL 1\n";

    echo str_contains(
        lint("module M { protected function f() {} }\n"),
        'syntax error') ? "reject ok: protected function\n" : "FAIL 2\n";

    echo str_contains(
        lint("module M;\n#[MyAttr]\nconst K = 1;\n"),
        'No syntax errors')
        ? "allow ok: attributed member-file const\n" : "FAIL 3\n";
}

module Claims { public function ghost; }

namespace {
try { Claims\ghost(); echo "LEAK\n"; }
catch (\Error $e) { echo $e->getMessage(), "\n"; }

$dir = __DIR__ . '/mod123_tmp';
@mkdir($dir);
file_put_contents($dir . '/m.php', "<?php\nmodule GfA { public function t; }\n");
file_put_contents($dir . '/f.php', <<<'PHP'
<?php
module GfA;
function t(): int { return strlen("xyz") + count([1]); }   // both resolve global via fallback
PHP);
require $dir . '/m.php';
require $dir . '/f.php';
var_dump(GfA\t());
}
--CLEAN--
<?php
$dir = __DIR__ . '/mod123_tmp';
@unlink($dir . '/m.php');
@unlink($dir . '/f.php');
@rmdir($dir);
?>
--EXPECTF--
reject ok: static function
reject ok: protected function
allow ok: attributed member-file const
Call to undefined function Claims\ghost()
int(4)
