--TEST--
PHP Modules: the deferred surface check runs on entry, whatever the body does or the optimizer elides
--DESCRIPTION--
The check concerns the declaration, not the returned value, so it runs on entry
(ZEND_MODULE_VERIFY_DECL). A body that never returns is still checked. A return the
optimizer proves well-typed, whose VERIFY_RETURN_TYPE it elides, is still checked. A check
that failed runs again on the next call.
--INI--
opcache.enable_cli=1
opcache.optimization_level=-1
--FILE--
<?php
namespace {
$dir = sys_get_temp_dir() . '/module_357_' . getmypid();
@mkdir($dir);
file_put_contents("$dir/N.php", '<?php module M; module N { public F; }');
file_put_contents("$dir/F.php", '<?php module M\N; class F {
    public function throws(): U { throw new \LogicException("body ran"); }
    public function elided(): ?U { return null; }
}');
file_put_contents("$dir/U.php", '<?php module M\N; class U {}');
spl_autoload_register(function ($c) use ($dir) {
    $map = ['M\N' => 'N', 'M\N\F' => 'F', 'M\N\U' => 'U'];
    if (isset($map[$c])) require "$dir/{$map[$c]}.php";
});
}

module M {
    internal N;
    public function call(string $m): void { (new N\F())->$m(); }
}

namespace {
    foreach (['throws', 'elided', 'elided'] as $m) {
        try {
            M\call($m);
            echo $m, ": ok\n";
        } catch (Throwable $e) {
            echo $m, ': ', get_class($e), ': ', $e->getMessage(), "\n";
        }
    }
    array_map('unlink', glob("$dir/*.php"));
    rmdir($dir);
}
--EXPECT--
throws: Error: The return type of M\N\F::throws() references "M\N\U", which is less visible than M\N\F (declare a public supertype instead)
elided: Error: The return type of M\N\F::elided() references "M\N\U", which is less visible than M\N\F (declare a public supertype instead)
elided: Error: The return type of M\N\F::elided() references "M\N\U", which is less visible than M\N\F (declare a public supertype instead)
