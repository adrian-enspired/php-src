--TEST--
Modules: internal properties are hidden outside the module for subclasses and ArrayObject
--FILE--
<?php
module M {
    public class C {
        internal int $secret = 42;
        public int $pub = 1;
        public function inside(): array {
            return [array_keys(iterator_to_array(@new \ArrayObject($this))), count(@new \ArrayObject($this))];
        }
    }
}
class Ext extends M\C {}

foreach ([new M\C, new Ext] as $o) {
    echo get_class($o), "\n";
    echo json_encode(array_keys((array) $o)), ' ', json_encode($o), ' ', json_encode(get_object_vars($o)), "\n";
    echo json_encode(array_keys(iterator_to_array(@new ArrayObject($o)))), ' ', count(@new ArrayObject($o)), "\n";
    echo json_encode($o->inside()), "\n";
}
?>
--EXPECT--
M\C
["pub"] {"pub":1} {"pub":1}
["pub"] 1
[["secret","pub"],2]
Ext
["pub"] {"pub":1} {"pub":1}
["pub"] 1
[["secret","pub"],2]
