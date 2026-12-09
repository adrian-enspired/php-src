--TEST--
PHP Modules: a public signature may name any type at least as visible as its declaration
--FILE--
<?php
module M {
    internal class S {}
    internal class T {}

    internal module N {
        // F is reachable only within M: it may name N's public members and M's internals
        public class F {
            public static function make(): self { return new self(); }
            public function own(): F { return $this; }
            public function up(): \M\S { return new \M\S(); }
            public function sibling(): \M\A\H { return new \M\A\H(); }
        }
        public function mk(): F { return new F(); }
    }

    internal module A {
        public class H {}
    }

    // an internal class's surface may name types as visible as itself
    internal class C {
        public T $t;
        public function t(): T { return new T(); }
    }

    public function go(): array {
        $f = N\F::make();
        return [get_class($f->own()), get_class($f->up()), get_class($f->sibling()),
            get_class(N\mk()), get_class((new C())->t())];
    }
}
echo implode("\n", M\go()), "\n";
?>
--EXPECT--
M\N\F
M\S
M\A\H
M\N\F
M\T
