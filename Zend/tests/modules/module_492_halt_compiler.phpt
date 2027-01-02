--TEST--
Modules: __halt_compiler() ends a module file, as it ends any file
--FILE--
<?php
module M {
    public class C {}
    const OFFSET = __COMPILER_HALT_OFFSET__;
}

namespace {
    var_dump(get_class(new M\C));
    $data = file_get_contents(__FILE__, false, null, __COMPILER_HALT_OFFSET__);
    var_dump(trim($data), M\OFFSET === __COMPILER_HALT_OFFSET__);
}

__halt_compiler();
payload after the halt
--EXPECT--
string(3) "M\C"
string(22) "payload after the halt"
bool(true)
