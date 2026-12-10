--TEST--
Modules: the public-surface check sees bare and qualified type names alike
--DESCRIPTION--
A member file's own visibility is its claim in another file, so the check runs when the
method is entered. A bare reference inside a membership file resolves namespace-relatively ("Impl" -> "F\Impl"),
so a reference can fall through to an external symbol. A check that matched only fully-qualified
names would silently pass on the majority of real code, which writes bare names. Both spellings
of the same member must be treated alike.
--FILE--
<?php
$dir = __DIR__ . '/mod136_tmp';
@mkdir($dir);
file_put_contents($dir . '/manifest.php', "<?php\nmodule F { public Api; internal Impl; }\n");

$php = getenv('TEST_PHP_EXECUTABLE');
foreach ([
    'bare'       => 'Impl',
    'qualified'  => '\F\Impl',
] as $label => $type) {
    file_put_contents($dir . '/m.php',
        "<?php\nmodule F;\nclass Impl {}\nclass Api { public function leak(): $type { return new Impl(); } }\n");
    file_put_contents($dir . '/r.php',
        "<?php\nrequire __DIR__.'/manifest.php'; require __DIR__.'/m.php'; (new F\\Api)->leak(); echo \"NOT CAUGHT\\n\";");
    $out = shell_exec(escapeshellarg($php) . ' -n ' . escapeshellarg($dir . '/r.php') . ' 2>&1');
    printf("%-11s: %s\n", $label,
        str_contains($out, 'F\\Impl", which is not reachable from outside the module') ? 'caught' : trim($out));
}

// a public member is fine
file_put_contents($dir . '/m.php',
    "<?php\nmodule F;\nclass Impl {}\nclass Api { public function fine(): Api { return \$this; } }\n");
file_put_contents($dir . '/r.php',
    "<?php\nrequire __DIR__.'/manifest.php'; require __DIR__.'/m.php'; echo \"public ok\\n\";");
echo trim(shell_exec(escapeshellarg($php) . ' -n ' . escapeshellarg($dir . '/r.php') . ' 2>&1')), "\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/mod136_tmp';
foreach (glob($dir . '/*.php') as $f) { @unlink($f); }
@rmdir($dir);
?>
--EXPECT--
bare       : caught
qualified  : caught
public ok
