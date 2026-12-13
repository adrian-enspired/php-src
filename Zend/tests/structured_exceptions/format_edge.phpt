--TEST--
Structured exception: nested exceptions, reference cycles, exit() while formatting
--FILE--
<?php
final class E extends RuntimeException implements StructuredException {
    case A;
    protected function template(): string { return 'me={me}'; }
}
$a = new E(E::A);
$a2 = $a->withContext(me: $a);
echo $a2->getMessage(), "\n";
$arr = [1]; $arr[] = &$arr;
echo (new E(E::A, me: $arr))->getMessage(), "\n";
class Bye { function __toString(): string { echo "bye\n"; exit(0); } }
echo (new E(E::A, me: new Bye))->getMessage(), "\n";
echo "unreached\n";
?>
--EXPECT--
me=E::A: me={me}
me=[1, *RECURSION*]
bye
