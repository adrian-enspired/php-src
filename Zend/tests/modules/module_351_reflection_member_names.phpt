--TEST--
PHP Modules: ReflectionModule::getMemberClasses() / getMemberFunctions() / getMemberConstants()
--FILE--
<?php
namespace X\Y;

module Z {
    public const VERSION = '1';
    internal const SECRET = 's';
    public class Inline {}
    internal function helper() {}
    public function api() {}

    Ui\Button;                         // member name X\Y\Z\Button
    Legacy\Button as Old;              // member name X\Y\Z\Old
    internal Store;
    public function Sub\make;
    internal function Sub\check as verify;
    public const Sub\LIMIT;            // no `as`: a constant keeps its name
    public const Sub\K as L;
    internal Nested;                   // a nested module claim, never loaded
    public module Open { public class W {} }
}

// a member file: Store is claimed, Unclaimed is not (and is loaded)
eval('module X\Y\Z; class Store {} class Unclaimed {}');

$m = new \ReflectionModule('X\Y\Z');
$all = \ReflectionModule::IS_PUBLIC | \ReflectionModule::IS_MODULE_INTERNAL;
foreach (['getMemberClasses', 'getMemberFunctions', 'getMemberConstants'] as $f) {
    echo $f, "\n";
    echo '  public:   ', implode(', ', $m->$f()), "\n";
    echo '  internal: ', implode(', ', $m->$f(\ReflectionModule::IS_MODULE_INTERNAL)), "\n";
    echo '  all:      ', implode(', ', $m->$f($all)), "\n";
    echo '  none:     ', implode(', ', $m->$f(0)), "\n";
}
echo 'Open: ', implode(', ', (new \ReflectionModule('X\Y\Z\Open'))->getMemberClasses()), "\n";
var_dump(\ReflectionModule::IS_PUBLIC === \ReflectionMethod::IS_PUBLIC, \ReflectionModule::IS_MODULE_INTERNAL === \ReflectionMethod::IS_MODULE_INTERNAL);
?>
--EXPECT--
getMemberClasses
  public:   X\Y\Z\Inline, X\Y\Z\Button, X\Y\Z\Old, X\Y\Z\Open
  internal: X\Y\Z\Store, X\Y\Z\Nested
  all:      X\Y\Z\Inline, X\Y\Z\Button, X\Y\Z\Old, X\Y\Z\Store, X\Y\Z\Nested, X\Y\Z\Open
  none:     
getMemberFunctions
  public:   X\Y\Z\api, X\Y\Z\make
  internal: X\Y\Z\helper, X\Y\Z\verify
  all:      X\Y\Z\helper, X\Y\Z\api, X\Y\Z\make, X\Y\Z\verify
  none:     
getMemberConstants
  public:   X\Y\Z\VERSION, X\Y\Z\Sub\LIMIT, X\Y\Z\L
  internal: X\Y\Z\SECRET
  all:      X\Y\Z\VERSION, X\Y\Z\SECRET, X\Y\Z\Sub\LIMIT, X\Y\Z\L
  none:     
Open: X\Y\Z\Open\W
bool(true)
bool(true)
