<?php
/* Runs a load order in fresh processes: VM, opcache, file cache (cold, then a warm cache hit) and
 * preload (the first file preloaded, the rest required by the request). Prints one line per case:
 * the first error or warning, or "ok"; when the modes disagree, each mode's result. */

function claims_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        $p = "$dir/$f";
        is_dir($p) && !is_link($p) ? claims_rrmdir($p) : unlink($p);
    }
    rmdir($dir);
}

function claims_result(string $out): string
{
    /* Which declaration won matters: keep the earlier declaration's file name */
    $out = preg_replace('/\(previously declared in \/\S*\/([^\/:\s]+):\d+\)/', '(previously declared in $1)', $out);
    if (preg_match('/(?:Fatal error|Warning): (?:Uncaught \w+: )?(.*?) in \/\S+(?: on line \d+|:\d+)/', $out, $m)) {
        return $m[1];
    }
    $out = trim($out);
    return $out === '' ? '(no output)' : str_replace("\n", ' / ', $out);
}

/**
 * @param array<string,string> $files name => source (without "<?php\n")
 * @param list<string>         $order file names, required in this order
 * @param string               $use   code run after the last file
 * @param bool                 $preload false where preloading the first file means it doesn't exist
 *                                      at request time (a plain constant)
 */
function claims_case(string $base, string $name, array $files, array $order, string $use = '', bool $preload = true): void
{
    $dir = "$base/$name";
    claims_rrmdir($dir);
    mkdir($dir, 0777, true);
    mkdir("$dir/cache");
    foreach ($files as $f => $src) {
        file_put_contents("$dir/$f.php", "<?php\n$src\n");
    }
    $req = fn(array $names) => implode('', array_map(fn($f) => "require __DIR__ . '/$f.php';\n", $names));
    file_put_contents("$dir/main.php", "<?php\n" . $req($order) . "$use\necho \"ok\\n\";\n");
    file_put_contents("$dir/preload.php", "<?php\n" . $req([$order[0]]));
    file_put_contents("$dir/request.php", "<?php\n" . $req(array_slice($order, 1)) . "$use\necho \"ok\\n\";\n");

    $php = escapeshellarg(PHP_BINARY) . ' -n -d display_errors=1 -d error_reporting=-1';
    $oc = ' -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d opcache.file_update_protection=0';
    $fc = $oc . ' -d opcache.file_cache=' . escapeshellarg("$dir/cache") . ' -d opcache.file_cache_only=1';
    $main = ' ' . escapeshellarg("$dir/main.php") . ' 2>&1';
    $modes = [
        'vm'      => "$php$main",
        'opcache' => "$php$oc$main",
        'cold'    => "$php$fc$main",
        'warm'    => "$php$fc$main",
        'preload' => "$php$oc -d opcache.preload=" . escapeshellarg("$dir/preload.php")
                     . ' ' . escapeshellarg("$dir/request.php") . ' 2>&1',
    ];
    if (!$preload) {
        unset($modes['preload']);
    }
    $results = [];
    foreach ($modes as $mode => $cmd) {
        $results[$mode] = claims_result((string) shell_exec($cmd));
    }
    if (count(array_unique($results)) === 1) {
        echo "$name: {$results['vm']}\n";
    } else {
        echo "$name: MODES DIFFER\n";
        foreach ($results as $mode => $r) {
            echo "  $mode: $r\n";
        }
    }
}

/* Claim first, then the other declaration; and the other declaration first, then the claim. */
function claims_both(string $base, string $name, array $files, string $claim, string $other, string $use = '',
    bool $preload_other = true): void
{
    claims_case($base, "$name/claim-first", $files, [$claim, $other], $use);
    claims_case($base, "$name/other-first", $files, [$other, $claim], $use, $preload_other);
}
