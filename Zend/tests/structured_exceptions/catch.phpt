--TEST--
Structured exception: cases in catch lists
--FILE--
<?php
final class RepoError extends RuntimeException implements StructuredException {
    case NotFound;
    case Unavailable;
}

function attempt(Throwable $t): void {
    try {
        throw $t;
    } catch (RepoError::Unavailable $e) {
        echo "unavailable\n";
    } catch (RepoError::NotFound | LogicException $e) {
        echo "not found or logic: ", $e::class, "\n";
    } catch (Unknown::Case $e) {
        echo "unreachable\n";
    } catch (Exception $e) {
        echo "other: ", $e::class, "\n";
    }
}

attempt(new RepoError(RepoError::NotFound));
attempt(RepoError::Unavailable);
attempt(new LogicException);
attempt(new RuntimeException);
?>
--EXPECT--
not found or logic: RepoError
unavailable
not found or logic: LogicException
other: RuntimeException
