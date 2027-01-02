--TEST--
Modules: attributes allowed on a module definition block (top-level or nested), rejected on membership/claim
--DESCRIPTION--
Attributes describe a module's definition, so they are permitted only on a `module { }`
block that actually defines the module -- top-level or nested. They are not permitted on
a body-less membership directive ("module M;") or a nested forward-claim ("module Inner;"),
which merely reference a definition living elsewhere and have no single home for the metadata.
--FILE--
<?php
namespace {
    #[Attribute(Attribute::TARGET_MODULE)]
    class Meta { public function __construct(public string $s = "") {} }
}

#[Meta("outer")]
module Outer {
    #[\Meta("inner")]
    public module Inner {
        public class C {}
    }
}

namespace {
    echo "outer: ", (new ReflectionModule("Outer"))->getAttributes("Meta")[0]->newInstance()->s, "\n";
    echo "inner: ", (new ReflectionModule("Outer\Inner"))->getAttributes("Meta")[0]->newInstance()->s, "\n";

    function reject(string $label, string $code): void {
        $f = tempnam(sys_get_temp_dir(), 'mattr'); @unlink($f); $f .= '.php';
        file_put_contents($f, "<?php\n" . $code);
        $out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg($f) . ' 2>&1');
        @unlink($f);
        echo $label, ": ", preg_match('/(?:Fatal|Parse) error: (.*?) in \//', $out, $m) ? $m[1] : 'UNEXPECTED: ' . trim($out), "\n";
    }

    echo "-- placement --\n";
    reject('top-level membership', '#[Meta] module M;');
    reject('nested-module claim', 'module Outer2 { #[Meta] public Inner2; }');
}
--EXPECT--
outer: outer
inner: inner
-- placement --
top-level membership: syntax error, unexpected token ";", expecting "{"
nested-module claim: Attributes are not supported on a module's forward declaration; place them on the member's definition instead
