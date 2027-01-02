--TEST--
Modules: unserialize() recreates an internal object outside its module; allowed_classes still limits it
--DESCRIPTION--
Caches, sessions and queues sit outside the module, so unserialize() recreates an internal object
anywhere, with its internal properties. `new` is still gated, and allowed_classes applies as for any
class. A module that must not be unserialized throws from __unserialize().
--FILE--
<?php
module M {
    internal class Token {
        public function __construct(internal string $secret = '') {}
        public function check(string $s): bool { return $s === $this->secret; }
    }
    internal class Sealed {
        public function __unserialize(array $data): void { throw new \LogicException('M\Sealed cannot be unserialized'); }
    }
    function token(string $s): object { return new Token($s); }
    function sealed(): object { return new Sealed(); }
}

namespace {
    $data = serialize(M\token('s3cret'));
    $copy = unserialize($data);
    var_dump(get_class($copy), $copy->check('s3cret'));
    try { $copy->secret; } catch (Error $e) { echo $e->getMessage(), "\n"; }
    try { new M\Token('x'); } catch (Error $e) { echo $e->getMessage(), "\n"; }

    var_dump(get_class(unserialize($data, ['allowed_classes' => false])));
    var_dump(get_class(unserialize($data, ['allowed_classes' => ['M\Token']])));

    try { unserialize(serialize(M\sealed())); } catch (LogicException $e) { echo $e->getMessage(), "\n"; }
}
?>
--EXPECT--
string(7) "M\Token"
bool(true)
Cannot access internal module property M\Token::$secret from outside its module
Cannot access internal module member "M\Token" from outside its module
string(22) "__PHP_Incomplete_Class"
string(7) "M\Token"
M\Sealed cannot be unserialized
