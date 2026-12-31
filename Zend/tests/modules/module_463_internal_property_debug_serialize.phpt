--TEST--
Modules: internal properties in var_dump, print_r, var_export and serialize
--FILE--
<?php
module M {
    public class C {
        internal int $secret = 42;
        public int $pub = 1;
    }
}

namespace {
    $c = new M\C;
    var_dump($c);
    echo print_r($c, true), "\n";
    var_export($c); echo "\n";
    $s = serialize($c);
    echo str_replace("\0", '\0', $s), "\n";
    var_dump(unserialize($s) == $c);
    // A `~` key maps onto the property when its visibility differs, as `*` and private keys do.
    class D { public int $secret = 0; }
    var_dump(unserialize("O:1:\"D\":1:{s:9:\"\0~\0secret\";i:7;}"));
}
--EXPECT--
object(M\C)#1 (2) {
  ["secret":internal]=>
  int(42)
  ["pub"]=>
  int(1)
}
M\C Object
(
    [secret:internal] => 42
    [pub] => 1
)

\M\C::__set_state(array(
   'secret' => 42,
   'pub' => 1,
))
O:3:"M\C":2:{s:9:"\0~\0secret";i:42;s:3:"pub";i:1;}
bool(true)
object(D)#2 (1) {
  ["secret"]=>
  int(7)
}
