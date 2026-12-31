--TEST--
Modules: ReflectionModule member lookups take an optional ModuleMemberKind
--FILE--
<?php
namespace {
    // opcache.preload declares inline members at startup; xor keeps one expectation for both modes.
    function lazy(bool $declared): bool { return $declared xor (bool) ini_get('opcache.preload'); }
}

module M { class S {} internal function s() {} internal const S = 1; public function Gone; }

namespace {
    $r = new ReflectionModule('M');
    foreach ([null, ModuleMemberKind::ClassLike, ModuleMemberKind::Function, ModuleMemberKind::Constant] as $k) {
        $l = $k ? $k->name : 'any';
        echo "$l: ", var_export($r->hasMember('S', $k), true), ' ';
        try { echo $r->getSymbolVisibility('S', $k), ' loaded=', var_export($k === null || $k === ModuleMemberKind::ClassLike ? lazy($r->isMemberLoaded('S', $k)) : $r->isMemberLoaded('S', $k), true); } catch (ReflectionException $e) { echo $e->getMessage(); }
        echo "\n";
    }
    echo 'Gone fn: ', $r->getSymbolVisibility('Gone', ModuleMemberKind::Function), ' loaded=', var_export($r->isMemberLoaded('Gone', ModuleMemberKind::Function), true), "\n";
    var_dump($r->hasMember('Gone', ModuleMemberKind::ClassLike));
    try { $r->hasMember('S', 'x'); } catch (TypeError $e) { echo $e->getMessage(), "\n"; }
}
--EXPECT--
any: true public loaded=false
ClassLike: true public loaded=false
Function: true internal loaded=true
Constant: true internal loaded=true
Gone fn: public loaded=false
bool(false)
ReflectionModule::hasMember(): Argument #2 ($kind) must be of type ?ModuleMemberKind, string given
