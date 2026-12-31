--TEST--
Modules: instanceof/catch cache a module class only where it may be used; a shared slot never skips the gate
--FILE--
<?php
module M {
    internal class I {}
    internal class IE extends \Exception {}
    public class P {}
    public class Box {
        public static function make(): object { return new I; }
        public static function fail(): never { throw new IE('thrown'); }
        public static function bind(\Closure $c): \Closure { return \Closure::bind($c, null, static::class); }
    }
}
namespace {
    function outside(object $o) {
        // instanceof and new share the class slot for M\I
        var_dump($o instanceof M\I);
        try { new M\I; echo "LEAKED\n"; } catch (Error $e) { echo $e->getMessage(), "\n"; }
    }
    $i = M\Box::make();
    outside($i);
    outside($i);

    $f = function () {
        $r = [];
        $r[] = (new stdClass) instanceof M\I;
        try { $r[] = get_class(new M\I); } catch (Error $e) { $r[] = 'denied'; }
        return $r;
    };
    echo json_encode(M\Box::bind($f)()), "\n";
    echo json_encode($f()), "\n";
    echo json_encode(M\Box::bind($f)()), "\n";

    function catcher() {
        // catch and new share the class slot for M\IE
        try { M\Box::fail(); } catch (M\IE $e) { echo "caught ", $e->getMessage(), "\n"; }
        try { new M\IE; echo "LEAKED\n"; } catch (Error $e) { echo $e->getMessage(), "\n"; }
    }
    catcher();
    catcher();
}
?>
--EXPECT--
bool(true)
Cannot access internal module member "M\I" from outside its module
bool(true)
Cannot access internal module member "M\I" from outside its module
[false,"M\\I"]
[false,"denied"]
[false,"M\\I"]
caught thrown
Cannot access internal module member "M\IE" from outside its module
caught thrown
Cannot access internal module member "M\IE" from outside its module
