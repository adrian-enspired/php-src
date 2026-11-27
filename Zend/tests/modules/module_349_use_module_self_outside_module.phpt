--TEST--
Modules: `use module::X;` outside a module is a compile error
--FILE--
<?php
foreach (['use module::X;', 'use module::Sub\X as Y;', 'use function module::f;',
          'use const module::K;', 'namespace N; use module::X;'] as $code) {
    $out = shell_exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code) . ' 2>&1');
    echo preg_match('/Fatal error: (Cannot use "[^"]+" outside a module)/', $out, $m) ? $m[1] : "UNEXPECTED: $out", "\n";
}
// `Module` stays an ordinary name outside a module
echo shell_exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg('class Module { const K = 1; } use Module as M; echo M::K, "\n";') . ' 2>&1');
?>
--EXPECT--
Cannot use "module::X" outside a module
Cannot use "module::Sub\X" outside a module
Cannot use "module::f" outside a module
Cannot use "module::K" outside a module
Cannot use "module::X" outside a module
1
