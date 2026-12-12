--TEST--
Inline try: try: in an argument list stays a named argument
--FILE--
<?php
function f(...$args) { var_dump($args); }
f(try: 1);
?>
--EXPECT--
array(1) {
  ["try"]=>
  int(1)
}
