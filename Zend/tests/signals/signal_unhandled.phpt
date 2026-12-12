--TEST--
Signal: an uncaught sprung trap is an unhandled signal
--FILE--
<?php
function divide(int $a, int $b): int|DomainException {
    return $b === 0 ? DomainException::signal('Division by zero') : intdiv($a, $b);
}
$n = divide(99, 0) + 5;
?>
--EXPECTF--
Fatal error: Unhandled signal DomainException: Division by zero (from divide() at %s:3) in %s:5
Stack trace:
#0 {main}
  thrown in %s on line 5
