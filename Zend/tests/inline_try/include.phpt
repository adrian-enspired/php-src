--TEST--
Inline try: bubble returns from an included file
--FILE--
<?php
class AppError extends Exception {}
$file = __DIR__ . '/include.inc';
file_put_contents($file, '<?php $x = try : AppError::signal("inc"); return "unreached";');
var_dump(get_class(include $file));
?>
--CLEAN--
<?php @unlink(__DIR__ . '/include.inc'); ?>
--EXPECT--
string(8) "AppError"
