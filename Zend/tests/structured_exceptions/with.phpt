--TEST--
Structured exception: withContext() and withPrevious() copy
--FILE--
<?php
final class E extends Exception implements StructuredException {
    protected function template(): string {
        return 'a={a} b={b} prev={p}';
    }
}
$e = new E(a: 1);
$w = $e->withContext(b: 2);
var_dump($e->getMessage(), $w->getMessage(), $w === $e);
$p = $w->withPrevious(new LogicException('x'));
var_dump($p->getPrevious()->getMessage(), $w->getPrevious());
var_dump($e->withContext(['a' => 9])->getMessage());
?>
--EXPECT--
string(18) "a=1 b={b} prev={p}"
string(16) "a=1 b=2 prev={p}"
bool(false)
string(1) "x"
NULL
string(18) "a=9 b={b} prev={p}"
