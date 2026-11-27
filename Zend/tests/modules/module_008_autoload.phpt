--TEST--
Modules: autoload with a PSR-4-style loader (inline member via its module; member file by name)
--FILE--
<?php
$dir = __DIR__ . '/mod008';
@mkdir($dir . '/src/User', 0777, true);

file_put_contents($dir . '/src/User.php', <<<'PHP'
<?php
namespace Vendor;
module User {
    public class Profile {
        public function __construct(public string $name = "anon") {}
    }
    public Auth\PasswordChecker;   // claim keys on the tail -> Vendor\User\PasswordChecker
}
PHP);

file_put_contents($dir . '/src/User/PasswordChecker.php', <<<'PHP'
<?php
module Vendor\User;
namespace Auth;
class PasswordChecker {
    public function tag(): string { return "checker"; }
}
PHP);

spl_autoload_register(function (string $name) use ($dir): void {
    if (!str_starts_with($name, 'Vendor\\')) return;
    $rel = str_replace('\\', '/', substr($name, strlen('Vendor\\')));
    $file = $dir . '/src/' . $rel . '.php';
    echo "[autoload] $name\n";
    if (is_file($file)) require $file;
});

$p = new Vendor\User\Profile("adrian");
echo $p->name, " ", $p::class, "\n";

$c = new Vendor\User\PasswordChecker();
echo $c->tag(), " ", $c::class, "\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod008';
@unlink($dir . '/src/User/PasswordChecker.php');
@unlink($dir . '/src/User.php');
@rmdir($dir . '/src/User');
@rmdir($dir . '/src');
@rmdir($dir);
?>
--EXPECT--
[autoload] Vendor\User\Profile
[autoload] Vendor\User
adrian Vendor\User\Profile
[autoload] Vendor\User\PasswordChecker
checker Vendor\User\Auth\PasswordChecker
