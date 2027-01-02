--TEST--
Modules: nested-module member files hold at depth, and across `as` aliases and sub-namespaces
--DESCRIPTION--
A member file of a nested module ("module A\B\C\D;") names its members in that module's
namespace at any depth, and composes with the other member-naming features: a sub-namespace
inside a nested module, an `as` alias on a nested module's claim, and the ancestor rule (a
nested module reaching its enclosing module's internals).
--FILE--
<?php
$dir = __DIR__ . '/mod133_tmp';
@mkdir($dir);

file_put_contents($dir . '/manifest.php', <<<'PHP'
<?php
module A\B {
    internal Secret;
    public module C {
        public module D {
            public Plain;
            public Sub\Deep;
        }
        public Ui\Button;
        public Legacy\Button as Old;
        public Probe;
    }
}
PHP);

file_put_contents($dir . '/secret.php', <<<'PHP'
<?php
module A\B;
class Secret { public static function tag() : string { return "b-secret"; } }
PHP);

file_put_contents($dir . '/deep3.php', <<<'PHP'
<?php
module A\B\C\D;
class Plain { public function me() : Plain { return $this; } }
PHP);

file_put_contents($dir . '/deep3sub.php', <<<'PHP'
<?php
module A\B\C\D;
namespace module::Sub;
class Deep { public function me() : Deep { return $this; } }
PHP);

file_put_contents($dir . '/ui.php', <<<'PHP'
<?php
module A\B\C;
namespace module::Ui;
class Button {}
PHP);

file_put_contents($dir . '/legacy.php', <<<'PHP'
<?php
module A\B\C;
namespace module::Legacy;
class Button {}
PHP);

file_put_contents($dir . '/probe.php', <<<'PHP'
<?php
module A\B\C;
class Probe {
    // the ancestor rule: C is nested beneath B, so B's internals are in scope
    public static function ancestorInternal() : string { return \A\B\Secret::tag(); }
}
PHP);

foreach (['manifest','secret','deep3','deep3sub','ui','legacy','probe'] as $f) {
    require "$dir/$f.php";
}

echo "3 levels             : ", get_class((new A\B\C\D\Plain())->me()), "\n";
echo "3 levels + sub-ns    : ", get_class((new A\B\C\D\Deep())->me()), "\n";
echo "`as` alias           : ", get_class(new A\B\C\Old()), "\n";
echo "plain member         : ", get_class(new A\B\C\Button()), "\n";
echo "ancestor internal    : ", A\B\C\Probe::ancestorInternal(), "\n";
echo "outside is denied    : ";
try { A\B\Secret::tag(); echo "LEAKED\n"; } catch (\Error $e) { echo "denied: ", $e->getMessage(), "\n"; }
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod133_tmp';
foreach (glob($dir . '/*.php') as $f) { @unlink($f); }
@rmdir($dir);
?>
--EXPECT--
3 levels             : A\B\C\D\Plain
3 levels + sub-ns    : A\B\C\D\Sub\Deep
`as` alias           : A\B\C\Legacy\Button
plain member         : A\B\C\Ui\Button
ancestor internal    : b-secret
outside is denied    : denied: Cannot access internal module member "A\B\Secret" from outside its module
