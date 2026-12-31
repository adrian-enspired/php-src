--TEST--
Modules: internal-method flag must not alias strict_types (regression, bit 31)
--FILE--
<?php
declare(strict_types=1);
module M {
    public class S {
        public function pub(): string { return "pub"; }
        internal function sec(): string { return "sec"; }
        public function reach(): string { return $this->sec(); }
    }
}

namespace {
    $s = new M\S();
    echo $s->pub(), "\n";
    echo $s->reach(), "\n";
    try {
        $s->sec();
        echo "LEAKED\n";
    } catch (\Error $e) {
        echo $e->getMessage(), "\n";
    }
}
--EXPECT--
pub
sec
Cannot call internal method M\S::sec() from outside its module
