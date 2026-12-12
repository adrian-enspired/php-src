--TEST--
Signal: throwing throws a copy in thrown mode
--FILE--
<?php
class NotFound extends RuntimeException {
    public readonly int $id;
    public function __construct(int $id) {
        $this->id = $id;
        parent::__construct("No user $id", 404);
    }
}

$s = NotFound::signal(id: 42);
try {
    throw $s;
} catch (NotFound $e) {
    var_dump($e === $s, (bool) $e, $e->id, $e->getCode(), $e->getLine(), count($e->getTrace()));
    var_dump($e->signalOrigin === $s->signalOrigin);
    echo $e, "\n";
}
var_dump((bool) $s, $s->getLine());

$inner = LogicException::signal('inner');
$outer = RuntimeException::signal('outer', 0, $inner);
try {
    throw $outer;
} catch (RuntimeException $e) {
    var_dump($e->getPrevious() === $inner);
}
?>
--EXPECTF--
bool(false)
bool(true)
int(42)
int(404)
int(12)
int(0)
bool(true)
NotFound: No user 42 (from {main} at %ssignal_throw.php:10) in %ssignal_throw.php:12
Stack trace:
#0 {main}
bool(false)
int(10)
bool(true)
