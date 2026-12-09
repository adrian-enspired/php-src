--TEST--
PHP Modules: ReflectionModule autoloads an unloaded module, as ReflectionClass does
--FILE--
<?php
spl_autoload_register(function ($c) {
    echo "autoload($c)\n";
    if ($c === 'M') eval('module M { public class C {} internal module N {} }');
    if ($c === 'NotAModule') eval('class NotAModule {}');
    if ($c === 'Boom') throw new RuntimeException('boom');
});
var_dump((new ReflectionModule('M'))->getName());
var_dump((new ReflectionModule('\M\N'))->getName());   // loaded with M: no autoload
foreach (['Nope', 'NotAModule', 'Boom'] as $n) {
    try {
        new ReflectionModule($n);
    } catch (Throwable $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
?>
--EXPECT--
autoload(M)
string(1) "M"
string(3) "M\N"
autoload(Nope)
ReflectionException: Module "Nope" does not exist
autoload(NotAModule)
ReflectionException: Module "NotAModule" does not exist
autoload(Boom)
RuntimeException: boom
