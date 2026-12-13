--TEST--
Structured exception: engine constructor, hooks, context expansion
--FILE--
<?php
final class Plain extends Exception implements StructuredException {}

final class Hooked extends Exception implements StructuredException {
    case A;
    public array $seen = [];
    public function __construct(?StructuredException $case = null, ?Throwable $previous = null, mixed ...$context) {
        $this->seen = [$this->case === $case, $this->context];
    }
}

final class CallsParent extends Exception implements StructuredException {
    public function __construct(?StructuredException $case = null, ?Throwable $previous = null, mixed ...$context) {
        parent::__construct('message');
    }
}

var_dump((new Plain)->getMessage(), (new Plain)->case);
var_dump((new Plain(context: ['a' => 1]))->context);
var_dump((new Plain(null, null, ['a' => 1]))->context);
var_dump((new Plain(null, null, ['a' => 1], b: 2))->context);
var_dump((new Plain(item: ['a' => 1]))->context);
var_dump((new Hooked(Hooked::A, k: 'v'))->seen);
var_dump((new Plain(context: ['case' => 1, 'previous' => 2]))->context);

foreach ([
    fn() => new Plain(Hooked::A),
    fn() => new Hooked(),
    fn() => new CallsParent(),
] as $f) {
    try {
        $f();
    } catch (Throwable $e) {
        echo $e::class, ": ", $e->getMessage(), "\n";
    }
}
?>
--EXPECT--
string(5) "Plain"
NULL
array(1) {
  ["a"]=>
  int(1)
}
array(1) {
  ["a"]=>
  int(1)
}
array(2) {
  [0]=>
  array(1) {
    ["a"]=>
    int(1)
  }
  ["b"]=>
  int(2)
}
array(1) {
  ["item"]=>
  array(1) {
    ["a"]=>
    int(1)
  }
}
array(2) {
  [0]=>
  bool(true)
  [1]=>
  array(1) {
    ["k"]=>
    string(1) "v"
  }
}
array(2) {
  ["case"]=>
  int(1)
  ["previous"]=>
  int(2)
}
TypeError: Plain::__construct(): Argument #1 ($case) must be null, Plain has no cases
TypeError: Hooked::__construct(): Argument #1 ($case) must be a case of Hooked, null given
Error: Cannot call Exception::__construct() on structured exception CallsParent
