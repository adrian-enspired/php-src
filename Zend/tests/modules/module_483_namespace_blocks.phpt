--TEST--
Modules: namespace blocks in a module block (members, claims, member names, equivalence with member files)
--DESCRIPTION--
A namespace block inside a module declares members in a sub-namespace: internal unless claimed.
`namespace module::A {}` and `namespace M\A {}` are the same namespace; `namespace module:: {}` is
the module's own. Claims give member names (the tail, or `as`). An inline module and the same module
split into member files have the same names and the same reflection.
--FILE--
<?php
module I {
    public Store\Box; public function Store\make; public const Store\K; public const Store\L as LL;
    public Store\Alias as Renamed;
    namespace module::Store {
        class Box {} class Alias {} class Hidden {}
        function make() { return new Box; } function hidden() {}
        const K = 'k'; const L = 'l'; const H = 'h';
    }
    namespace I\Store { class Second {} }
    namespace module:: { class Own {} }
    public module Nest {}
    namespace module::Nest { class InOuter {} }      // same name as the nested module: I's member
    public function probe() { return [new Store\Hidden, Store\H, Store\hidden(...), new Store\Second, new Own, new Nest\InOuter]; }
}

namespace {
    $dir = __DIR__ . '/m483_tmp';
    @mkdir($dir);
    file_put_contents("$dir/def.php", "<?php\nmodule F { public Store\\Box; public function Store\\make; public const Store\\K; public const Store\\L as LL; public Store\\Alias as Renamed; }\n");
    file_put_contents("$dir/store.php", "<?php\nmodule F;\nnamespace module::Store;\nclass Box {} class Alias {} class Hidden {}\nfunction make() { return new Box; } function hidden() {}\nconst K = 'k'; const L = 'l'; const H = 'h';\n");
    require "$dir/def.php";
    require "$dir/store.php";

    echo count(I\probe()), " module code reaches unclaimed members\n";
    foreach (['I', 'F'] as $m) {
        echo "-- $m\n";
        echo get_class(new ("$m\\Box")), ' ', get_class(("$m\\make")()), ' ', constant("$m\\Store\\K"), constant("$m\\LL"), ' ', get_class(new ("$m\\Renamed")), "\n";
        foreach (["$m\\Store\\Hidden", "$m\\Store\\H", "$m\\Store\\hidden"] as $n) {
            try {
                if (str_ends_with($n, 'H')) { constant($n); } elseif (str_ends_with($n, 'hidden')) { $n(); } else { new $n; }
                echo "$n reachable\n";
            } catch (Error $e) { echo $e->getMessage(), "\n"; }
        }
        $r = new ReflectionModule($m);
        echo implode(' ', $r->getMemberClasses()), ' | ', implode(' ', $r->getMemberFunctions()), ' | ', implode(' ', $r->getMemberConstants()), "\n";
        foreach (['Store\Box', 'Store\Hidden', 'Store\K', 'Store\H', 'Store\hidden', 'Renamed'] as $s) echo $r->getSymbolVisibility($s), ' ';
        echo "\n";
    }
}
?>
--CLEAN--
<?php
$dir = __DIR__ . '/m483_tmp';
@unlink("$dir/def.php");
@unlink("$dir/store.php");
@rmdir($dir);
?>
--EXPECT--
6 module code reaches unclaimed members
-- I
I\Store\Box I\Store\Box kl I\Store\Alias
Cannot access internal module member "I\Store\Hidden" from outside its module
Cannot access internal module constant I\Store\H from outside its module
Cannot call internal module function I\Store\hidden() from outside its module
I\Box I\Renamed I\Nest | I\make I\probe | I\Store\K I\LL
public internal public internal internal public 
-- F
F\Store\Box F\Store\Box kl F\Store\Alias
Cannot access internal module member "F\Store\Hidden" from outside its module
Cannot access internal module constant F\Store\H from outside its module
Cannot call internal module function F\Store\hidden() from outside its module
F\Box F\Renamed | F\make | F\Store\K F\LL
public internal public internal internal public