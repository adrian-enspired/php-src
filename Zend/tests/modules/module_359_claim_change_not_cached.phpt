--TEST--
Modules: a member file's visibility follows its claim, not the state its cached compile saw
--EXTENSIONS--
opcache
--SKIPIF--
<?php
if (substr(PHP_OS, 0, 3) == 'WIN') die('skip not for Windows');
?>
--FILE--
<?php
$dir = __DIR__ . '/mod359_tmp';
@mkdir($dir);
@mkdir($dir . '/fc');
file_put_contents($dir . '/member.php', "<?php\nmodule Sm;\nclass Tok { public function t() { return 'tok'; } }\n");
file_put_contents($dir . '/main.php', <<<'PHP'
<?php
require __DIR__ . '/manifest.php';
require __DIR__ . '/member.php';
$n = "Sm\\Tok";
try { echo (new $n)->t(), "\n"; } catch (\Error $e) { echo $e->getMessage(), "\n"; }
PHP);

$php = getenv('TEST_PHP_EXECUTABLE');
$run = function (string $claim) use ($dir, $php) {
    file_put_contents($dir . '/manifest.php', "<?php\nmodule Sm { $claim Tok; }\n");
    touch($dir . '/manifest.php', time() + 2 * ++$GLOBALS['tick']);
    clearstatcache();
    echo "$claim: ", shell_exec(escapeshellarg($php) . ' -n -d opcache.enable_cli=1'
        . ' -d opcache.file_cache=' . escapeshellarg($dir . '/fc') . ' -d opcache.file_cache_only=1'
        . ' -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=0 '
        . escapeshellarg($dir . '/main.php'));
};
$tick = 0;
$run('public');     // compiles and caches member.php
$run('internal');   // member.php comes from the cache
$run('public');
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod359_tmp';
exec('rm -rf ' . escapeshellarg($dir));
?>
--EXPECT--
public: tok
internal: Cannot access internal module member "Sm\Tok" from outside its module
public: tok
