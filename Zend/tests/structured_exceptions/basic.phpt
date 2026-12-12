--TEST--
Structured exception: cases, context, templated message
--FILE--
<?php
final class RepoError extends RuntimeException implements StructuredException {
    case NotFound;
    case Unavailable;

    protected function template(): string {
        return match ($this->case) {
            self::NotFound => 'No {entity} with id {id}',
            self::Unavailable => "Repository unavailable: {$this->getPrevious()?->getMessage()}",
        };
    }
}

$e = new RepoError(RepoError::NotFound, entity: 'user', id: 42);
var_dump($e instanceof StructuredException, $e->case === RepoError::NotFound, $e->context);
var_dump($e->getMessage(), $e->getCode(), (new ReflectionClass($e))->isFinal());
echo $e, "\n";

$s = RepoError::signal(RepoError::Unavailable, new LogicException('db down'));
var_dump($s->getMessage(), (bool) $s, $s->getPrevious()->getMessage());

echo match ($e->case) {
    RepoError::NotFound => "not found\n",
    RepoError::Unavailable => "unavailable\n",
};
var_dump(RepoError::NotFound->getMessage(), RepoError::NotFound->name, RepoError::NotFound->case === RepoError::NotFound);
echo new RepoError(RepoError::NotFound, entity: '{id}', id: 1), "\n";
?>
--EXPECTF--
bool(true)
bool(true)
array(2) {
  ["entity"]=>
  string(4) "user"
  ["id"]=>
  int(42)
}
string(18) "No user with id 42"
int(0)
bool(true)
RepoError::NotFound: No user with id 42 in %sbasic.php:14
Stack trace:
#0 {main}
string(31) "Repository unavailable: db down"
bool(false)
string(7) "db down"
not found
string(24) "No {entity} with id {id}"
string(8) "NotFound"
bool(true)
RepoError::NotFound: No {id} with id 1 in %sbasic.php:27
Stack trace:
#0 {main}
