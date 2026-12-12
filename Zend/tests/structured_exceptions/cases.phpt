--TEST--
Structured exception: backed cases, immutability, throwing a case
--FILE--
<?php
final class HttpError: int extends RuntimeException implements StructuredException {
    case NotFound = 404;
    case Gone = 410;
}

var_dump(HttpError::Gone->getCode(), (new HttpError(HttpError::NotFound))->getCode());
var_dump((bool) HttpError::Gone, HttpError::Gone->getFile(), HttpError::Gone->getLine());

try {
    HttpError::Gone->context = ['x' => 1];
} catch (Error $e) {
    echo $e->getMessage(), "\n";
}

try {
    throw HttpError::Gone;
} catch (HttpError $e) {
    var_dump($e === HttpError::Gone, $e->case === HttpError::Gone, (bool) $e, $e->getLine(), $e->getCode());
}

function find(int $id): array|HttpError {
    return HttpError::NotFound->withContext(id: $id);
}
$r = find(5);
var_dump($r->case === HttpError::NotFound, $r->context, (bool) $r, $r->signalOrigin->function);
var_dump(HttpError::NotFound->context);
echo HttpError::Gone, "\n";
?>
--EXPECTF--
int(410)
int(404)
bool(false)
string(0) ""
int(0)
Cannot modify structured exception case HttpError::Gone
bool(false)
bool(true)
bool(true)
int(17)
int(410)
bool(true)
array(1) {
  ["id"]=>
  int(5)
}
bool(false)
string(4) "find"
array(0) {
}
HttpError::Gone
Stack trace:
#0 {main}
