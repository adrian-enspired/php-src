--TEST--
Modules: internal properties enumerate as nonpublic outside the module, for subclasses and ArrayObject
--FILE--
<?php
module M {
    public class C {
        internal int $secret = 42;
        public int $pub = 1;
        public function inside(): array {
            return [get_object_vars($this), array_keys(iterator_to_array(@new \ArrayObject($this))), count(@new \ArrayObject($this))];
        }
    }
}

namespace {
    class Ext extends M\C {}

    foreach ([new M\C, new Ext] as $o) {
        echo get_class($o), "\n";
        echo json_encode(get_object_vars($o)), ' ', json_encode($o), ' ', str_replace("\0", '\0', implode(',', array_keys((array) $o))), "\n";
        echo json_encode(array_keys(iterator_to_array(@new ArrayObject($o)))), ' ', count(@new ArrayObject($o)), "\n";
        echo json_encode($o->inside()), "\n";
    }
}
--EXPECT--
M\C
{"pub":1} {"pub":1} \0~\0secret,pub
["pub"] 1
[{"secret":42,"pub":1},["pub"],1]
Ext
{"pub":1} {"pub":1} \0~\0secret,pub
["pub"] 1
[{"secret":42,"pub":1},["pub"],1]
