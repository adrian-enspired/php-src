--TEST--
Modules: name collisions between modules and class-likes name the module, not its backing class
--FILE--
<?php
foreach ([
    'module M1 {} module M1 {}',
    'module M2 {} namespace { class M2 {} }',
    'module M3 {} namespace { interface M3 {} }',
    'namespace { interface M4 {} } module M4 {}',
    'namespace { trait M5 {} } module M5 {}',
    'namespace { enum M6 {} } module M6 {}',
    'module M7 { public module N {} public module N {} }',
] as $i => $code) {
    $f = __DIR__ . "/module_305_$i.inc";
    file_put_contents($f, "<?php\n$code\n");
    $out = shell_exec((getenv('TEST_PHP_EXECUTABLE') ?: PHP_BINARY) . ' -n ' . escapeshellarg($f) . ' 2>&1');
    @unlink($f);
    echo preg_replace('/ in \/.*| \(declared in .*\)/', '', strtok(trim($out), "\n")), "\n";
}
?>
--EXPECT--
Fatal error: Cannot declare "M1": a module with that name already exists
Fatal error: Cannot declare "M2": a module with that name already exists
Fatal error: Cannot declare "M3": a module with that name already exists
Fatal error: Cannot declare module "M4": an interface with that name already exists
Fatal error: Cannot declare module "M5": a trait with that name already exists
Fatal error: Cannot declare "M6": a module with that name already exists
Fatal error: Cannot declare "M7\N": a module with that name already exists
