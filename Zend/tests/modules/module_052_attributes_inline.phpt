--TEST--
Modules: attributes on inline module members (every kind), with module-aware name resolution
--FILE--
<?php
namespace {
    #[\Attribute(\Attribute::TARGET_ALL)]
    class Tag { public function __construct(public string $v) {} }

    interface Base {}
}

module App {
    #[\Attribute(\Attribute::TARGET_ALL)]
    public class Local { public function __construct(public string $v) {} }

    #[\Tag("cls")]                    public class C implements \Base {}
    #[\Tag("iface")]                  public interface Contract {}
    #[\Tag("trait")]                  public trait Helper {}
    #[\Tag("enum")]                   public enum E: string { case X = "x"; }
    #[\Tag("const")]                  public const K = 1;
    #[Local("bare")]                  public class UsesLocal {}
    #[\Tag("intern")]                 internal class Secret {}
}

namespace {
    function tagOf(array $attrs): string {
        return $attrs === [] ? "NONE" : $attrs[0]->getName() . ":" . $attrs[0]->newInstance()->v;
    }

    echo tagOf((new ReflectionClass(App\C::class))->getAttributes()), "\n";
    echo tagOf((new ReflectionClass(App\Contract::class))->getAttributes()), "\n";
    echo tagOf((new ReflectionClass(App\Helper::class))->getAttributes()), "\n";
    echo tagOf((new ReflectionClass(App\E::class))->getAttributes()), "\n";
    echo tagOf((new ReflectionConstant("App\K"))->getAttributes()), "\n";

    echo tagOf((new ReflectionClass(App\UsesLocal::class))->getAttributes()), "\n";

    $sec = new ReflectionClass(App\Secret::class);
    echo tagOf($sec->getAttributes()), " visibility=", (new ReflectionModule("App"))->getSymbolVisibility("App\Secret"), "\n";
    try { new App\Secret(); echo "LEAK\n"; } catch (\Error $e) { echo "internal still denied: ", $e->getMessage(), "\n"; }
}
--EXPECT--
Tag:cls
Tag:iface
Tag:trait
Tag:enum
Tag:const
App\Local:bare
Tag:intern visibility=internal
internal still denied: Cannot access internal module member "App\Secret" from outside its module
