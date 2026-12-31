--TEST--
Modules: per-block imports (top level, module blocks, namespace blocks); nothing is inherited
--DESCRIPTION--
Each of the file's top level, each module block and each namespace block has its own imports, which
apply to the code after them in that scope. A block inherits nothing; an outer block's imports are
restored after an inner block. Top-level imports serve module attributes.
--FILE--
<?php
namespace Lib {
    #[\Attribute] class Tag { function __construct(public string $v) {} }
    class Thing {}
    class Other {}
}

use Lib\Tag;
use Lib\Thing as T;

#[Tag('top')]
module App {
    public function seesTop() { return T::class; }           // top-level alias not inherited
    use Lib\Other as T;
    public function afterUse() { return T::class; }          // source order: now Lib\Other
    namespace module::Sub {
        function inner() { return T::class; }                // the module block's alias not inherited
        use Lib\Thing as T;
        function innerUse() { return T::class; }
    }
    public function Sub\inner; public function Sub\innerUse;
    public function restored() { return T::class; }          // restored after the namespace block
    use module::Sub;
    public function viaModule() { return (new \ReflectionFunction(Sub\inner(...)))->getName(); }
    public module In { public function f() { return T::class; } }
}

namespace {
    echo App\seesTop(), "\n", App\afterUse(), "\n", App\inner(), "\n", App\innerUse(), "\n";
    echo App\restored(), "\n", App\viaModule(), "\n", App\In\f(), "\n";
    echo (new ReflectionModule('App'))->getAttributes()[0]->newInstance()->v, "\n";
    echo class_exists('T', false) ? 'T' : 'no global T', "\n";
}
?>
--EXPECT--
App\T
Lib\Other
App\Sub\T
Lib\Thing
Lib\Other
App\Sub\inner
App\In\T
top
no global T
