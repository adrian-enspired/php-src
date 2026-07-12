--TEST--
Modules: module static properties on the backing class (M::$x / module::$x)
--FILE--
<?php
module Counter {
    public static int $count = 0;
    public static string $label = "n";

    public static function bump(): void { module::$count++; }
    public static function tag(): string { return module::$label; }
}

Counter::bump();
Counter::bump();
Counter::bump();
echo Counter::$count, "\n";

Counter::$count = 100;
echo Counter::$count, "\n";

Counter::$label = "hits";
echo Counter::tag(), "\n";
?>
--EXPECT--
3
100
hits
