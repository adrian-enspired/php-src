--TEST--
Modules: a module is not a class - ReflectionClass and the other class reflectors reject it
--DESCRIPTION--
class_exists() and get_declared_classes() do not report a module, and neither does
reflection of classes: ReflectionClass, ReflectionClassConstant, ReflectionMethod and
ReflectionProperty throw "Class ... does not exist" for a module (top-level or nested).
ReflectionModule reflects it; ::class works on its name like on any name. Member classes are
ordinary classes.
--FILE--
<?php
module M {
    public const K = 1;
    public class A {}
    internal class B {}
    public module N {}
}

foreach ([
    fn() => new ReflectionClass('M'),
    fn() => new ReflectionClass('\M'),
    fn() => new ReflectionClass('M\N'),
    fn() => new ReflectionClassConstant('M', '\K'),
    fn() => ReflectionMethod::createFromMethodName('M::x'),
    fn() => new ReflectionProperty('M', 'x'),
    fn() => (new ReflectionClass('M\A'))->isSubclassOf('M'),
] as $f) {
    try { $f(); echo "LEAK\n"; } catch (ReflectionException $e) { echo $e->getMessage(), "\n"; }
}

var_dump(class_exists('M'), M::class, (new ReflectionModule('M'))->getName());

// Member classes remain ordinary instantiable/cloneable classes.
$a = new ReflectionClass('M\A');
var_dump($a->isInstantiable(), $a->isCloneable());
$b = new ReflectionClass('M\B');
var_dump($b->isInstantiable(), $b->isCloneable());

// The engine guard is unchanged.
try { new M(); } catch (\Error $e) { echo $e->getMessage(), "\n"; }
?>
--EXPECT--
Class "M" does not exist
Class "\M" does not exist
Class "M\N" does not exist
Class "M" does not exist
Class "M" does not exist
Class "M" does not exist
Class "M" does not exist
bool(false)
string(1) "M"
string(1) "M"
bool(true)
bool(true)
bool(true)
bool(true)
Cannot instantiate module M
