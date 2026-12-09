--TEST--
PHP Modules: the deferred (runtime) surface check judges against the declaration's reach too
--FILE--
<?php
// F's file compiles before its module N is loaded, so its visibility, and U's (unclaimed),
// are decided on first return.
$dir = sys_get_temp_dir() . '/module_356_' . getmypid();
@mkdir($dir);
file_put_contents("$dir/N.php", '<?php module M; module N { public F; }');
file_put_contents("$dir/F.php", '<?php module M\N; class F {
    public function own(): F { return $this; }
    public function unclaimed(): U { return new U(); }
}');
file_put_contents("$dir/U.php", '<?php module M\N; class U {}');
spl_autoload_register(function ($c) use ($dir) {
    $map = ['M\N' => 'N', 'M\N\F' => 'F', 'M\N\U' => 'U'];
    if (isset($map[$c])) require "$dir/{$map[$c]}.php";
});
module M {
    internal N;
    public function call(string $m): string { return get_class((new N\F())->$m()); }
}
foreach (['own', 'unclaimed'] as $m) {
    try {
        $r = M\call($m);
        echo $m, ': ', $r, "\n";
    } catch (Error $e) {
        echo $m, ': ', $e->getMessage(), "\n";
    }
}
array_map('unlink', glob("$dir/*.php"));
rmdir($dir);
?>
--EXPECT--
own: M\N\F
unclaimed: the return type of M\N\F::unclaimed() references "M\N\U", which is less visible than M\N\F (declare a public supertype instead)
