--TEST--
Signal: creation, signal mode, origin
--FILE--
<?php
function divide(int $a, int $b): int|DomainException {
    if ($b === 0) {
        return DomainException::signal('Division by zero');
    }
    return intdiv($a, $b);
}

$s = divide(1, 0);
var_dump((bool) $s, $s instanceof DomainException, $s->getMessage());
var_dump($s->getFile() === __FILE__, $s->getLine(), $s->getTrace());
var_dump($s->signalOrigin);
echo $s, "\n";
var_dump(isset($s->nope), $s->nope ?? 'default', $s == $s);
var_dump((new Exception)->signalOrigin);
?>
--EXPECTF--
bool(false)
bool(true)
string(16) "Division by zero"
bool(true)
int(4)
array(0) {
}
object(SignalOrigin)#%d (3) {
  ["function"]=>
  string(6) "divide"
  ["file"]=>
  string(%d) "%ssignal_basic.php"
  ["line"]=>
  int(4)
}
DomainException: Division by zero (from divide() at %ssignal_basic.php:4)
Stack trace:
#0 {main}
bool(false)
string(7) "default"
bool(true)
NULL
