--TEST--
Modules: a property in a module block is a compile error; bare variables stay syntax errors
--FILE--
<?php
function lint(string $code): string {
    $f = tempnam(sys_get_temp_dir(), 'mnp') . '.php';
    file_put_contents($f, "<?php\n" . $code);
    $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    preg_match('/(Fatal error|Parse error): (.*?) in /', $out, $m);
    return $m ? "$m[1]: $m[2]" : trim($out);
}
foreach ([
    'module M { public int $x; }',
    'module M { internal $x; }',
    'module M { public $x = 1, $y; }',
    'module M { int $x; }',
    'module M { ?Foo $x; }',
    'module M { public class C {} module::C $x; }',
    'module M { #[A] public int $x; }',
    'namespace V; module M { module N { int $x; } }',
    'module M { $x; }',
    'module M { $a = 1; }',
    'module M { public static int $x; }',
] as $code) {
    echo $code, "\n    ", lint($code), "\n";
}
?>
--EXPECT--
module M { public int $x; }
    Fatal error: Module M cannot include properties
module M { internal $x; }
    Fatal error: Module M cannot include properties
module M { public $x = 1, $y; }
    Fatal error: Module M cannot include properties
module M { int $x; }
    Fatal error: Module M cannot include properties
module M { ?Foo $x; }
    Fatal error: Module M cannot include properties
module M { public class C {} module::C $x; }
    Fatal error: Module M cannot include properties
module M { #[A] public int $x; }
    Fatal error: Module M cannot include properties
namespace V; module M { module N { int $x; } }
    Fatal error: Module V\M\N cannot include properties
module M { $x; }
    Parse error: syntax error, unexpected variable "$x"
module M { $a = 1; }
    Parse error: syntax error, unexpected variable "$a"
module M { public static int $x; }
    Parse error: syntax error, unexpected token "static"
