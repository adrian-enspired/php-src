--TEST--
Signal: traps spring the Signal
--FILE--
<?php
class Box { public int $v; }
function g($s) { yield from $s; }

$s = LogicException::signal('nope');

$uses = [
    'add' => fn() => $s + 5,
    'neg' => fn() => -$s,
    'bitwise not' => fn() => ~$s,
    'int cast' => fn() => (int) $s,
    'float cast' => fn() => (float) $s,
    'dim read' => fn() => $s['x'],
    'isset dim' => fn() => isset($s['x']),
    'undefined method' => fn() => $s->nope(),
    'undefined property' => fn() => $s->nope,
    'protected property' => fn() => $s->message,
    'foreach' => function () use ($s) { foreach ($s as $x) {} },
    'spread array' => fn() => [...$s],
    'spread args' => fn() => max(...$s),
    'yield from' => function () use ($s) { foreach (g($s) as $x) {} },
    'int param' => fn() => (fn(int $x) => $x)($s),
    'string param' => fn() => (fn(string $x) => $x)($s),
    'return' => fn() => (function () use ($s): int { return $s; })(),
    'typed property' => function () use ($s) { $b = new Box; $b->v = $s; },
    'internal string param' => fn() => strlen($s),
    'internal string param (zpp)' => fn() => str_repeat($s, 1),
    'internal int param' => fn() => intdiv($s, 1),
    'compound assign' => function () use ($s) { $t = $s; $t += 1; },
    'increment' => function () use ($s) { $t = $s; $t++; },
    'dynamic property write' => function () use ($s) { $t = $s; $t->x = 1; },
    'nested property write' => function () use ($s) { $t = $s; $t->x[] = 1; },
];

foreach ($uses as $name => $use) {
    try {
        $use();
        echo "$name: not trapped\n";
    } catch (LogicException $e) {
        echo "$name: sprang", $e === $s ? ' (same instance!)' : '', "\n";
    } catch (Throwable $e) {
        echo "$name: ", $e::class, ": ", $e->getMessage(), "\n";
    }
}

// not trapped
var_dump(!$s, $s ? 1 : 2, $s instanceof LogicException, $s === $s, "x$s" !== "", (string) $s !== "");
var_dump(json_encode($s) !== false, is_string(serialize($s)) , (fn(Stringable $x) => true)($s));
var_dump(method_exists($s, 'nope'), is_callable([$s, 'nope']), property_exists($s, 'nope'));
?>
--EXPECT--
add: sprang
neg: sprang
bitwise not: sprang
int cast: sprang
float cast: sprang
dim read: sprang
isset dim: sprang
undefined method: sprang
undefined property: sprang
protected property: sprang
foreach: sprang
spread array: sprang
spread args: sprang
yield from: sprang
int param: sprang
string param: sprang
return: sprang
typed property: sprang
internal string param: sprang
internal string param (zpp): sprang
internal int param: sprang
compound assign: sprang
increment: sprang
dynamic property write: sprang
nested property write: sprang
bool(true)
int(2)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(false)
bool(false)
bool(false)
