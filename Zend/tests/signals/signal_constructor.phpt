--TEST--
Signal: signal() runs the constructor with new's rules
--FILE--
<?php
class Priv extends Exception {
    private function __construct() { parent::__construct('private'); }
    public static function make(): static { return static::signal(); }
}
abstract class Abs extends Exception {}
class Needs extends Exception {
    public function __construct(int $id) { parent::__construct("id $id"); }
}

var_dump(Priv::make()->getMessage());
foreach ([
    fn() => Priv::signal(),
    fn() => Abs::signal(),
    fn() => Needs::signal(),
    fn() => Needs::signal(1, bogus: 2),
] as $f) {
    try {
        $f();
    } catch (Error $e) {
        echo $e::class, ": ", $e->getMessage(), "\n";
    }
}
var_dump(Needs::signal(id: 7)->getMessage());

$e = ErrorException::signal('x', 0, E_WARNING, 'given.php', 7);
var_dump($e->getFile(), $e->getLine());

class Repo { public function find() { return LogicException::signal(); } }
var_dump((new Repo)->find()->signalOrigin->function);
?>
--EXPECT--
string(7) "private"
Error: Call to private Priv::__construct() from global scope
Error: Cannot instantiate abstract class Abs
ArgumentCountError: Too few arguments to function Needs::__construct(), 0 passed and exactly 1 expected
Error: Unknown named parameter $bogus
string(4) "id 7"
string(9) "given.php"
int(7)
string(10) "Repo::find"
