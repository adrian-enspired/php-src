--TEST--
Modules: every module has a backing class (identity marker), even with no static members
--FILE--
<?php
module Widgets {
    public class Button {}
    internal class Rivet {}
}

namespace {
    var_dump(class_exists("Widgets"), (new ReflectionModule("Widgets"))->getName());

    try { new Widgets(); } catch (\Error $e) { echo $e->getMessage(), "\n"; }

    var_dump(new Widgets\Button instanceof Widgets\Button);
}
--EXPECT--
bool(false)
string(7) "Widgets"
Cannot instantiate module Widgets
bool(true)
