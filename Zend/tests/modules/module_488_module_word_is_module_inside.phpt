--TEST--
Modules: inside a module, Module::K means module::K; a class named Module is reached by its full name
--DESCRIPTION--
`module` is a keyword before `::`, whatever its case. Inside a module, `Module::K` is the module's own
constant or member, even when a class named Module is imported; the class is reached by its full name
or another alias. Outside a module, `Module::K` is the class.
--FILE--
<?php
namespace App {
    class Module {
        const K = 'App\Module::K';
        public static function name(): string { return 'App\Module::name()'; }
    }
}

module M {
    use App\Module;
    use App\Module as AppModule;

    const K = 'M\K';
    public class Tag { const NAME = 'M\Tag::NAME'; }

    function inside(): array {
        return [Module::K, module::K, MODULE::Tag::NAME, \App\Module::K, AppModule::K, \App\Module::name()];
    }
}

namespace {
    use App\Module;
    print_r(M\inside());
    echo Module::K, "\n";
}
?>
--EXPECT--
Array
(
    [0] => M\K
    [1] => M\K
    [2] => M\Tag::NAME
    [3] => App\Module::K
    [4] => App\Module::K
    [5] => App\Module::name()
)
App\Module::K
