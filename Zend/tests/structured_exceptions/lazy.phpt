--TEST--
Structured exception: lazy message, withPrevious() with context, escaped braces
--FILE--
<?php
final class RepoError extends RuntimeException implements StructuredException {
    case Unavailable;
    case Json;
    case Strict;
    case SelfRead;

    public static int $renders = 0;

    protected function template(): string {
        self::$renders++;
        return match ($this->case) {
            self::Unavailable => "Repository {repo} unavailable: {$this->getPrevious()?->getMessage()}",
            self::Json => 'json \{"id": {id}\}, path C:\dir',
            self::Strict => "needs {$this->context['id']}",
            self::SelfRead => "reads {$this->message}",
        };
    }
}

$e = RepoError::Unavailable->withPrevious(new PDOException('lost'), repo: 'users')->withContext(['extra' => 1]);
var_dump(RepoError::$renders, $e->context);
echo $e->getMessage(), "\n";
echo $e->getMessage(), "\n";
var_dump(RepoError::$renders);

echo RepoError::Json->withContext(id: 5)->getMessage(), "\n";
echo RepoError::Json->getMessage(), "\n";

$strict = RepoError::Strict;
echo "case created\n";
echo @$strict->getMessage(), "|\n";
echo $strict->withContext(id: 7)->getMessage(), "\n";

var_dump(RepoError::SelfRead->getMessage());
?>
--EXPECT--
int(0)
array(2) {
  ["repo"]=>
  string(5) "users"
  ["extra"]=>
  int(1)
}
Repository users unavailable: lost
Repository users unavailable: lost
int(1)
json {"id": 5}, path C:\dir
json {"id": {id}}, path C:\dir
case created
needs |
needs 7
string(6) "reads "
