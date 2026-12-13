--TEST--
Structured exception: message during construction, when armed, while rendering, and once rendered
--FILE--
<?php
final class E extends RuntimeException implements StructuredException {
    case A;

    public static int $renders = 0;

    public function __construct(?StructuredException $case = null, ?Throwable $previous = null, mixed ...$context) {
        var_dump($this->message);
        $this->message = 'set in constructor';
    }

    protected function template(): string {
        self::$renders++;
        $seen = $this->message;
        $helperSaw = $this->helper();
        $this->message = 'set in template';
        return "rendered (template saw \"$seen\", helper saw \"$helperSaw\", then \"{$this->message}\")";
    }

    private function helper(): string {
        return $this->message;
    }

    public function describe(): string {
        return strtoupper($this->message);
    }

    public function hasMessage(): bool {
        return isset($this->message);
    }

    public function append(string $text): void {
        $this->message .= $text;
    }

    public function overwrite(string $text): void {
        $this->message = $text;
    }
}

$e = new E(E::A);
var_dump(E::$renders);
echo $e->describe(), "\n";
echo $e->getMessage(), "\n";
var_dump(E::$renders);

$f = new E(E::A);
var_dump($f->hasMessage(), E::$renders);

$g = new E(E::A);
$g->append('!');
echo $g->getMessage(), "\n";

$h = new E(E::A);
$h->overwrite('explicit');
echo $h->getMessage(), "\n";
var_dump(E::$renders);

echo $h->withContext(x: 1)->getMessage(), "\n";
?>
--EXPECT--
string(0) ""
int(0)
RENDERED (TEMPLATE SAW "", HELPER SAW "", THEN "SET IN TEMPLATE")
rendered (template saw "", helper saw "", then "set in template")
int(1)
string(0) ""
bool(true)
int(2)
string(0) ""
rendered (template saw "", helper saw "", then "set in template")!
string(0) ""
explicit
int(3)
rendered (template saw "", helper saw "", then "set in template")
