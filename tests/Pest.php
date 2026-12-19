<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/**
 * Runs $task in $workers forked processes released at the same instant.
 * Each worker reports the short class name of what it threw, or "ok".
 *
 * @return array<string, int> outcome => count
 */
function runConcurrently(int $workers, Closure $task): array
{
    $startAt = microtime(true) + 0.5;
    $resultsFile = tempnam(sys_get_temp_dir(), 'race');

    DB::disconnect();

    $pids = [];
    for ($i = 0; $i < $workers; $i++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            time_sleep_until($startAt);

            try {
                $task();
                $outcome = 'ok';
            } catch (Throwable $e) {
                $outcome = class_basename($e);
            }

            DB::disconnect();
            file_put_contents($resultsFile, $outcome.PHP_EOL, FILE_APPEND | LOCK_EX);
            posix_kill(posix_getpid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    $outcomes = array_count_values(file($resultsFile, FILE_IGNORE_NEW_LINES));
    unlink($resultsFile);

    return $outcomes;
}
