--TEST--
Structured exception: formatting context values
--FILE--
<?php
enum Status: string { case Active = 'active'; }
final class E extends RuntimeException implements StructuredException {
    case Bad;
    protected function template(): string { return implode(' | ', array_map(fn($k) => "$k={{$k}}", array_keys($this->context))); }
}
class Plain { public $secret = 'x'; }
class Str { function __toString(): string { return "str!"; } }
class Boom { function __toString(): string { throw new Exception("nope"); } }
class Js implements JsonSerializable { function jsonSerialize(): mixed { return ['a' => 1, 'o' => new Plain, 'q' => 'say "hi"']; } }
class JsBoom implements JsonSerializable { function jsonSerialize(): mixed { throw new Exception("no"); } }
$f = fopen('php://memory', 'r');
$e = new E(E::Bad,
    s: 'text', i: 42, f: 0.1 + 0.2, one: 1.0, inf: INF, t: true, n: null,
    en: Status::Active, plain: new Plain, str: new Str, boom: new Boom,
    js: new Js, jsboom: new JsBoom, date: new DateTimeImmutable('2024-01-02 03:04:05', new DateTimeZone('UTC')),
    ex: new LogicException('inner'), exEmpty: new LogicException(), acase: E::Bad, exc: new E(E::Bad, x: 1),
    list: [1, 'two', [3, [4, [5]]]], map: ['k' => Status::Active, 5 => new Str], res: $f, closure: fn() => 1,
);
echo str_replace(' | ', "\n", $e->getMessage()), "\n";

?>
--EXPECTF--
s=text
i=42
f=0.30000000000000004
one=1.0
inf=INF
t=true
n=null
en=Status::Active
plain=Plain
str=str!
boom={boom}
js={"a": 1, "o": Plain, "q": "say \"hi\""}
jsboom={jsboom}
date=2024-01-02T03:04:05+00:00
ex=LogicException: inner
exEmpty=LogicException
acase=E::Bad
exc=E::Bad: x=1
list=[1, "two", [3, [4, [...]]]]
map={"k": Status::Active, "5": "str!"}
res=stream#%d
closure=Closure
