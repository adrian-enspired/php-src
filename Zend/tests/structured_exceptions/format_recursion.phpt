--TEST--
Structured exception: recursion guard while rendering and formatting
--FILE--
<?php
final class E extends RuntimeException implements StructuredException {
    case A;
    protected function template(): string { return 'value={v}'; }
}
class Holder implements JsonSerializable {
    public mixed $value = null;
    function jsonSerialize(): mixed { return $this->value; }
}
class Me implements JsonSerializable {
    function jsonSerialize(): mixed { return ['me' => $this]; }
}

$h = new Holder;
$a = new E(E::A, v: $h);
$h->value = $a;
echo $a->getMessage(), "\n";

$h2 = new Holder;
$b = new E(E::A, v: [$h2]);
$c = new E(E::A, v: $b);
$h2->value = $c;
echo $c->getMessage(), "\n";

echo (new E(E::A, v: new Me))->getMessage(), "\n";
?>
--EXPECT--
value=E::A
value=E::A: value=[E::A]
value={"me": *RECURSION*}
