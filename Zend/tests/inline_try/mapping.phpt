--TEST--
Inline try: mapping to classes and structured exception cases
--FILE--
<?php
class AppError extends Exception {}
final class RepoError extends RuntimeException implements StructuredException {
    case Unavailable;
    case Missing;

    protected function template(): string {
        return match ($this->case) {
            self::Unavailable => "Repository unavailable: {$this->getPrevious()?->getMessage()}",
            self::Missing => 'Missing {id}',
        };
    }
}
function boom() { throw new PDOException("connection lost"); }

$e = try (PDOException => AppError) ? boom();
var_dump(get_class($e), $e->getMessage(), get_class($e->getPrevious()), $e->signalOrigin->line);

$e = try (LogicException => AppError, PDOException => RepoError::Unavailable) ? boom();
var_dump($e->case === RepoError::Unavailable, $e->getMessage());

try {
    try (PDOException | LogicException => AppError) ! boom();
} catch (AppError $e) {
    echo "raised ", get_class($e->getPrevious()), "\n";
}

function find(): RepoError {
    return RepoError::Missing->withContext(id: 7);
}
function lookup(): string|RepoError {
    $x = try (RepoError::Missing) : throw find();
    return "found";
}
$r = lookup();
var_dump($r->case === RepoError::Missing, $r->getMessage(), $r->context, $r->getPrevious() instanceof RepoError);

foreach (['RepoError', 'stdClass', 'Nope'] as $target) {
    try {
        eval("try (PDOException => $target) ? boom();");
    } catch (Error $e) {
        echo $e->getMessage(), "\n";
    }
}
?>
--EXPECT--
string(8) "AppError"
string(15) "connection lost"
string(12) "PDOException"
int(16)
bool(true)
string(39) "Repository unavailable: connection lost"
raised PDOException
bool(true)
string(9) "Missing 7"
array(1) {
  ["id"]=>
  int(7)
}
bool(true)
Cannot convert to structured exception RepoError without a case
Cannot convert to stdClass, which is not an Exception class
Class "Nope" not found
