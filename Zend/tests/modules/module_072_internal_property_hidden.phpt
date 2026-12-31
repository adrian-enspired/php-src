--TEST--
Modules: internal properties enumerate like private/protected ones (get_object_vars, (array), json_encode, foreach)
--FILE--
<?php
module M {
    public class C {
        public int $pub = 1;
        internal string $secret = "s3cr3t";
        private string $priv = "p";
        public function inside(): array {
            $f = [];
            foreach ($this as $k => $v) $f[] = $k;
            return ['gov' => get_object_vars($this), 'cast' => (array)$this, 'json' => json_encode($this), 'foreach' => $f];
        }
    }
    public function f(C $c): array {
        $f = [];
        foreach ($c as $k => $v) $f[] = $k;
        return ['gov' => get_object_vars($c), 'json' => json_encode($c), 'foreach' => $f];
    }
}

namespace {
    function keys(array $a): string { return implode(',', array_map(fn($k) => str_replace("\0", '\0', $k), array_keys($a))); }
    $c = new M\C();

    echo "-- outside the module --\n";
    echo "get_object_vars: ", keys(get_object_vars($c)), "\n";
    echo "(array):         ", keys((array)$c), "\n";
    echo "json_encode:     ", json_encode($c), "\n";
    echo "foreach:         "; foreach ($c as $k => $v) echo "$k,"; echo "\n";

    echo "-- inside the class --\n";
    $in = $c->inside();
    echo "get_object_vars: ", keys($in['gov']), "\n";
    echo "(array):         ", keys($in['cast']), "\n";
    echo "json_encode:     ", $in['json'], "\n";
    echo "foreach:         ", implode(',', $in['foreach']), "\n";

    echo "-- inside the module, another scope --\n";
    $m = M\f($c);
    echo "get_object_vars: ", keys($m['gov']), "\n";
    echo "json_encode:     ", $m['json'], "\n";
    echo "foreach:         ", implode(',', $m['foreach']), "\n";
}
--EXPECT--
-- outside the module --
get_object_vars: pub
(array):         pub,\0~\0secret,\0M\C\0priv
json_encode:     {"pub":1}
foreach:         pub,
-- inside the class --
get_object_vars: pub,secret,priv
(array):         pub,\0~\0secret,\0M\C\0priv
json_encode:     {"pub":1}
foreach:         pub,secret,priv
-- inside the module, another scope --
get_object_vars: pub,secret
json_encode:     {"pub":1}
foreach:         pub,secret
