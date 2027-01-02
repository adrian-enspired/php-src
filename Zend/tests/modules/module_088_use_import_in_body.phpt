--TEST--
Modules: `use` imports written in a module block resolve inside it
--DESCRIPTION--
Imports belong to the block they are written in. An import in the module block resolves for the
module's members, as in any namespace (see module_482 for per-block scoping).
--FILE--
<?php
namespace Ext {
    interface Plug {}
}

module App\M {
    use Ext\Plug;

    public class Widget implements Plug {}
}

namespace {
    var_dump((new App\M\Widget) instanceof Ext\Plug);
    echo (new App\M\Widget)::class, "\n";
}
--EXPECT--
bool(true)
App\M\Widget
