--TEST--
Inline try: bubble unwinds pending calls, loops, finally and generators
--FILE--
<?php
class AppError extends Exception {}
function sig() { return AppError::signal("sig"); }
function pair($a, $b) { return [$a, $b]; }

function args(): array|AppError {
    return pair(1, pair(2, (try : sig())));
}
var_dump(get_class(args()));

function loops(): int|AppError {
    foreach ([1, 2] as $i) {
        foreach ([3] as $j) {
            $x = try : sig();
        }
    }
    return 0;
}
var_dump(get_class(loops()));

function fin(): int|AppError {
    try {
        $x = try : sig();
    } finally {
        echo "finally\n";
    }
    return 1;
}
var_dump(get_class(fin()));

function gen() {
    try {
        $x = try : sig();
        yield 1;
    } finally {
        echo "generator finally\n";
    }
}
$g = gen();
foreach ($g as $_) {}
var_dump(get_class($g->getReturn()));

function strict(): int {
    $x = try : sig();
    return 1;
}
try {
    strict();
} catch (AppError $e) {
    echo "sprung: ", $e->getMessage(), "\n";
}

function errorBubble() {
    return try (Error) : undefined_fn();
}
try {
    errorBubble();
} catch (Error $e) {
    echo $e->getMessage(), "\n";
}

function errorMapped(): AppError {
    return try (Error => AppError) : undefined_fn();
}
var_dump(errorMapped()->getMessage());
?>
--EXPECT--
string(8) "AppError"
string(8) "AppError"
finally
string(8) "AppError"
generator finally
string(8) "AppError"
sprung: sig
Cannot return Error as a signal; map it to an Exception class
string(41) "Call to undefined function undefined_fn()"
