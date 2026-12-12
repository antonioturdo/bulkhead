<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Storage\SlotLease;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;

/**
 * Behavior every slot store must have, run against each implementation.
 */
abstract class SlotStoreContractTestCase extends TestCase
{
    private const int CONCURRENT_PROCESSES = 8;

    protected FakeClock $clock;
    protected SlotStoreInterface $store;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
        $this->store = $this->createStore($this->clock);
    }

    abstract protected function createStore(FakeClock $clock): SlotStoreInterface;

    /**
     * Creates a store on the system clock for a forked process, sharing the slots of the other processes.
     *
     * Stores whose slots are not shared between processes skip the tests needing it.
     */
    protected function createStoreForProcess(): SlotStoreInterface
    {
        self::markTestSkipped('The slots of this store are not shared between processes');
    }

    /**
     * Fails when the backend is required (REQUIRE_STORAGES set, as in CI and Docker), skips the test otherwise.
     */
    protected static function backendUnavailable(string $message): never
    {
        if (getenv('REQUIRE_STORAGES') !== false && getenv('REQUIRE_STORAGES') !== '') {
            self::fail($message);
        }

        self::markTestSkipped($message);
    }

    public function testHandsOutSlotsUntilAllHeldAndFreesReleasedOnes(): void
    {
        $leases = [];
        for ($i = 0; $i < 3; ++$i) {
            $leases[] = $this->store->tryAcquire('payments', 3, 5000) ?? self::fail('No lease for a free slot');
        }

        self::assertCount(3, array_unique(array_map(static fn(SlotLease $lease): int => $lease->slot, $leases)));
        self::assertNull($this->store->tryAcquire('payments', 3, 5000));
        self::assertNotNull($this->store->tryAcquire('catalog', 1, 5000));

        $this->store->release($leases[1]);

        self::assertNotNull($this->store->tryAcquire('payments', 3, 5000));
        self::assertNull($this->store->tryAcquire('payments', 3, 5000));
    }

    public function testFreesSlotOnceLeaseExpiresWithoutLettingOldOwnerReleaseIt(): void
    {
        $expiredLease = $this->store->tryAcquire('payments', 1, 5000) ?? self::fail('No lease');

        $this->clock->advance(4999);
        self::assertNull($this->store->tryAcquire('payments', 1, 5000));

        $this->clock->advance(1);
        self::assertNotNull($this->store->tryAcquire('payments', 1, 5000));

        // the call holding the expired lease ends: the slot stays with its new owner
        $this->store->release($expiredLease);
        self::assertNull($this->store->tryAcquire('payments', 1, 5000));
    }

    public function testNeverAdmitsMoreConcurrentCallsThanSlots(): void
    {
        $intervalFiles = $this->runConcurrently(static function (SlotStoreInterface $store, string $intervalFile): void {
            $intervals = [];
            for ($iteration = 0; $iteration < 150; ++$iteration) {
                $lease = $store->tryAcquire('payments', 3, 5000);
                if ($lease === null) {
                    usleep(500);

                    continue;
                }

                $startTime = microtime(true);
                usleep(1000);
                $intervals[] = [$startTime, microtime(true)];
                $store->release($lease);
            }

            file_put_contents($intervalFile, serialize($intervals));
        });

        $events = [];
        foreach ($intervalFiles as $intervalFile) {
            /** @var list<array{float, float}> $intervals */
            $intervals = unserialize((string) file_get_contents($intervalFile));
            foreach ($intervals as [$startTime, $endTime]) {
                $events[] = [$startTime, 1];
                $events[] = [$endTime, -1];
            }
        }

        // ends before starts at the same instant: a slot released then taken is not an overlap
        usort($events, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $concurrentCalls = $maxConcurrentCalls = 0;
        foreach ($events as [, $change]) {
            $concurrentCalls += $change;
            $maxConcurrentCalls = max($maxConcurrentCalls, $concurrentCalls);
        }

        self::assertSame(3, $maxConcurrentCalls);
    }

    public function testFreesSlotOfKilledProcessBeforeLeaseExpires(): void
    {
        if (!\function_exists('pcntl_fork') || !\function_exists('posix_kill')) {
            static::backendUnavailable('The pcntl and posix extensions are needed for process tests');
        }

        $store = $this->createStoreForProcess();
        $readyFile = tempnam(sys_get_temp_dir(), 'bulkhead');
        self::assertIsString($readyFile);
        unlink($readyFile);

        $pid = pcntl_fork();
        if ($pid === 0) {
            $this->createStoreForProcess()->tryAcquire('payments', 1, 60_000);
            touch($readyFile);
            sleep(60);
            exit(0);
        }

        while (!file_exists($readyFile)) {
            usleep(1000);
        }
        unlink($readyFile);
        $leaseBeforeKill = $store->tryAcquire('payments', 1, 60_000);

        posix_kill($pid, \SIGKILL);
        pcntl_waitpid($pid, $status);

        self::assertNull($leaseBeforeKill);
        self::assertNotNull($store->tryAcquire('payments', 1, 60_000));
    }

    /**
     * Runs the work in concurrent processes, started together, each writing its results in its own file.
     *
     * @param \Closure(SlotStoreInterface, string): void $work
     *
     * @return list<string> the result files
     */
    private function runConcurrently(\Closure $work): array
    {
        if (!\function_exists('pcntl_fork')) {
            static::backendUnavailable('The pcntl extension is needed for concurrency tests');
        }

        // skips the test for stores not shared between processes
        $this->createStoreForProcess();

        $startTime = microtime(true) + 0.2;
        $pids = [];
        $resultFiles = [];

        for ($process = 0; $process < self::CONCURRENT_PROCESSES; ++$process) {
            $resultFile = tempnam(sys_get_temp_dir(), 'bulkhead');
            self::assertIsString($resultFile);
            $resultFiles[] = $resultFile;

            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    $store = $this->createStoreForProcess();
                    time_sleep_until($startTime);
                    $work($store, $resultFile);
                    $exitCode = 0;
                } catch (\Throwable) {
                    $exitCode = 255;
                }

                exit($exitCode);
            }

            $pids[] = $pid;
        }

        $exitCodes = [];
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $exitCodes[] = pcntl_wexitstatus($status);
        }

        self::assertNotContains(255, $exitCodes, 'A process failed');

        return $resultFiles;
    }
}
