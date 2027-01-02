--TEST--
Modules: abstract/trait/interface composition extended from outside; internal enforced only when reached
--FILE--
<?php
module Core {
    public interface Plugin { public function name(): string; }
    public trait Tagged { public function tag(): string { return "tag:" . static::class; } }
    public abstract class Base implements Plugin {
        use Tagged;
        public function __construct(public readonly int $id) {}
        abstract public function name(): string;
    }
    internal class Secret {}
}

namespace {
    class Widget extends Core\Base {
        public function name(): string { return "widget"; }
    }
    $w = new Widget(7);
    echo $w->name(), " ", $w->id, "\n";
    var_dump($w instanceof Core\Plugin, str_contains($w->tag(), "Widget"));

    function maybe(bool $run): string {
        if ($run) {
            $x = new Core\Secret();
            return "ran";
        }
        return "skipped";
    }
    echo maybe(false), "\n";

    try {
        maybe(true);
        echo "LEAK\n";
    } catch (\Error $e) {
        echo "denied when reached: ", $e->getMessage(), "\n";
    }
}
--EXPECT--
widget 7
bool(true)
bool(true)
skipped
denied when reached: Cannot access internal module member "Core\Secret" from outside its module
