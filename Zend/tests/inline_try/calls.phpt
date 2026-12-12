--TEST--
Inline try: calls pending outside the expression survive its catch
--FILE--
<?php
function boom() { throw new RuntimeException("boom"); }
function pair($a, $b) { return [$a, $b]; }
class C {
    function m($a, $b) { return "$a|$b"; }
}

var_dump(pair(1, try ? boom()));
var_dump((new C)->m("x", (try ? boom()) ?? "d"));
var_dump(pair(strtoupper("a"), pair(2, try ? boom())));
var_dump(new ArrayObject([try ? boom()])->count());
var_dump(try ? (try ! boom()));
?>
--EXPECT--
array(2) {
  [0]=>
  int(1)
  [1]=>
  NULL
}
string(3) "x|d"
array(2) {
  [0]=>
  string(1) "A"
  [1]=>
  array(2) {
    [0]=>
    int(2)
    [1]=>
    NULL
  }
}
int(1)
NULL
