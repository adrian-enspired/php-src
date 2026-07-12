--TEST--
Modules: "module" remains usable as a member name (semi-reserved); "internal" is a reserved modifier
--FILE--
<?php
class Registry {
    const module = 'a constant named module';
    public function module(): string { return 'a method named module'; }
}

$r = new Registry();
echo $r->module(), "\n";
echo Registry::module, "\n";

try {
    eval('class K { public function internal() {} }');
    echo "internal-as-method: no error\n";
} catch (\ParseError $e) {
    echo "internal-as-method: ParseError\n";
}
?>
--EXPECT--
a method named module
a constant named module
internal-as-method: ParseError
