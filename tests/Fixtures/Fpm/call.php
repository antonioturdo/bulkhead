<?php

declare(strict_types=1);

/*
 * Run by PHP-FPM: calls a slow service through a bulkhead with a guaranteed quota and a reserve of free workers.
 *
 * Prints how the call was decided (quota, burst or rejected) and the pid of the worker. An admitted call then lasts
 * until the file HOLD_FILE is deleted, or stops with a fatal error when EXHAUSTS_MEMORY is set.
 */

use Zeusi\Bulkhead\Bulkhead;
use Zeusi\Bulkhead\Event\CallAdmitted;
use Zeusi\Bulkhead\Pool\FpmStatusProbe;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Storage\ApcuSlotStore;
use Zeusi\Bulkhead\Strategy\FirstAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\PoolReserveStrategy;
use Zeusi\Bulkhead\Strategy\SlotStrategy;
use Zeusi\Bulkhead\Tests\Fixtures\RecordingEventListener;

require __DIR__ . '/../../../vendor/autoload.php';

$listener = new RecordingEventListener();
$quota = new SlotStrategy(new ApcuSlotStore(), Quota::createFromSlots((int) $_SERVER['QUOTA']));
$reserve = new PoolReserveStrategy(new FpmStatusProbe(), Reserve::createFromWorkers((int) $_SERVER['RESERVE']));
$bulkhead = new Bulkhead('payments', (int) $_SERVER['MAX_CHILDREN'], new FirstAdmittingStrategy([$quota, $reserve]), $listener);

$permit = $bulkhead->tryAcquire();
$event = $listener->flush()[0];
$decision = match (true) {
    !$event instanceof CallAdmitted => 'rejected',
    $event->strategy === $quota => 'quota',
    default => 'burst',
};

echo $decision, ' ', getmypid(), "\n";
while (ob_get_level() > 0) {
    ob_end_flush();
}
flush();

if ($permit !== null) {
    if (isset($_SERVER['EXHAUSTS_MEMORY'])) {
        // php.ini may set no limit, as in CI
        ini_set('memory_limit', '32M');
        $content = str_repeat('x', 64 * 1024 * 1024);
    }

    $deadline = microtime(true) + 30;
    while (file_exists($_SERVER['HOLD_FILE']) && microtime(true) < $deadline) {
        usleep(5_000);
        clearstatcache();
    }

    $permit->release();
    echo "released\n";
}
