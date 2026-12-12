--TEST--
Inline try: collect, raise and bubble on both channels
--FILE--
<?php
class AppError extends Exception {}
function ok() { return 42; }
function boom() { throw new RuntimeException("boom"); }
function sig() { return AppError::signal("sig"); }

var_dump(try ? ok());
var_dump(try ? boom());
var_dump(try ? sig());
var_dump(try ? boom() ?? 'default');
var_dump(try (LogicException) ? 5);

try {
    try (LogicException) ? boom();
} catch (RuntimeException $e) {
    echo "not matched: ", $e->getMessage(), "\n";
}

try {
    try ! sig();
} catch (AppError $e) {
    echo "raised: ", $e->getMessage(), " at line ", $e->getLine(), "\n";
}

function bubble(): int|AppError {
    $x = try : sig();
    return 1;
}
$r = bubble();
var_dump($r instanceof AppError, $r->getMessage());

function bubbleThrown(): int|RuntimeException {
    $x = try (RuntimeException) : boom();
    return 1;
}
$r = bubbleThrown();
var_dump(get_class($r), get_class($r->getPrevious()), $r->signalOrigin->function);
?>
--EXPECT--
int(42)
NULL
NULL
string(7) "default"
int(5)
not matched: boom
raised: sig at line 20
bool(true)
string(3) "sig"
string(16) "RuntimeException"
string(16) "RuntimeException"
string(12) "bubbleThrown"
