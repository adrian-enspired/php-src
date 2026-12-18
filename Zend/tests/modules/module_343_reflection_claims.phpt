--TEST--
Modules: ReflectionModule reports claimed members that are not loaded; isMemberLoaded() tells them apart
--FILE--
<?php
module M {
    public Thing;
    internal Sub\Other;
    internal Nested;
    class Here {}
}
$r = new ReflectionModule('M');
foreach (['Thing', 'Sub\Other', 'Other', 'M\Other', 'Here', 'Nested', 'Nope'] as $n) {
    echo $n, ': ', var_export($r->hasMember($n), true);
    try {
        echo ' ', $r->getSymbolVisibility($n), ' loaded=', var_export($r->isMemberLoaded($n), true);
    } catch (ReflectionException $e) {
        echo ' ', $e->getMessage();
    }
    echo "\n";
}
eval("module M;\nclass Thing {}\n");
echo 'Thing loaded=', var_export($r->isMemberLoaded('Thing'), true), "\n";
?>
--EXPECT--
Thing: true public loaded=false
Sub\Other: true internal loaded=false
Other: true internal loaded=false
M\Other: true internal loaded=false
Here: true public loaded=false
Nested: true internal loaded=false
Nope: false  Symbol "Nope" is not a member of module "M"
Thing loaded=true
