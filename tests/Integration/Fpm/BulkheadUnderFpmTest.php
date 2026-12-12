<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Integration\Fpm;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Tests\Fixtures\Fpm\FpmPool;
use Zeusi\Bulkhead\Tests\Fixtures\Fpm\FpmRequest;

/**
 * Runs a quota with a reserve of free workers under a real PHP-FPM, with slots in APCu.
 */
final class BulkheadUnderFpmTest extends TestCase
{
    private const int MAX_CHILDREN = 10;
    private const int QUOTA = 2;

    private string $holdFile;
    private ?FpmPool $pool = null;

    protected function setUp(): void
    {
        if (!\extension_loaded('apcu') || !\function_exists('posix_kill')) {
            self::phpFpmUnavailable('The apcu and posix extensions are needed for PHP-FPM tests');
        }

        $holdFile = tempnam(sys_get_temp_dir(), 'bulkhead');
        self::assertIsString($holdFile);
        $this->holdFile = $holdFile;
    }

    protected function tearDown(): void
    {
        $this->pool?->stop();
        if (isset($this->holdFile) && file_exists($this->holdFile)) {
            unlink($this->holdFile);
        }
    }

    #[DataProvider('provideProcessManagers')]
    public function testAdmitsQuotaThenBurstsWhileReserveIsIntact(string $processManager): void
    {
        $this->pool = $this->startPool($processManager);

        // each call is sent once the previous one was decided, and the admitted ones hold their workers
        $decisions = $calls = [];
        for ($i = 0; $i < 9; ++$i) {
            $calls[$i] = $this->sendCall(reserve: 3);
            [$decisions[]] = self::readDecision($calls[$i]);
        }

        // the 8th call finds 8 active workers out of 10, counting its own: less than 3 are free
        self::assertSame(['quota', 'quota', 'burst', 'burst', 'burst', 'burst', 'burst', 'rejected', 'rejected'], $decisions);

        // the running calls end: their slots are free again
        unlink($this->holdFile);
        for ($i = 0; $i < 7; ++$i) {
            self::assertSame('released', $calls[$i]->readLine());
        }

        self::assertSame('quota', self::readDecision($this->sendCall(reserve: 3))[0]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideProcessManagers(): iterable
    {
        yield 'every worker spawned at start' => ['static'];
        // the active-processes counter of PHP-FPM ignores for a while the workers just spawned
        yield 'a worker spawned for each call' => ['ondemand'];
    }

    public function testFreesSlotsOfKilledWorkers(): void
    {
        $this->pool = $this->startPool('static');

        // with a reserve as large as the pool, only the quota admits calls
        $calls = $pids = [];
        for ($i = 0; $i < self::QUOTA; ++$i) {
            $calls[$i] = $this->sendCall(reserve: self::MAX_CHILDREN);
            [$decision, $pids[]] = self::readDecision($calls[$i]);
            self::assertSame('quota', $decision);
        }

        [$decisionBeforeKill] = self::readDecision($this->sendCall(reserve: self::MAX_CHILDREN));
        self::assertSame('rejected', $decisionBeforeKill);

        foreach ($pids as $pid) {
            posix_kill($pid, \SIGKILL);
        }
        $killTime = microtime(true);

        // a killed worker exists until PHP-FPM collects it, long before its lease of a minute expires
        do {
            usleep(10_000);
            [$decision] = self::readDecision($this->sendCall(reserve: self::MAX_CHILDREN));
        } while ($decision === 'rejected' && microtime(true) - $killTime < 5);

        self::assertSame('quota', $decision, 'The slots of the killed workers were not freed');
    }

    public function testFreesSlotAtOnceAfterFatalError(): void
    {
        $this->pool = $this->startPool('static');

        // one call more than the slots: a slot lost by any of them would reject the last one
        for ($i = 0; $i <= self::QUOTA; ++$i) {
            $call = $this->sendCall(reserve: self::MAX_CHILDREN, exhaustsMemory: true);
            self::assertSame('quota', self::readDecision($call)[0]);
            self::assertStringNotContainsString('released', $call->readUntilEnd());
        }
    }

    private function startPool(string $processManager): FpmPool
    {
        // next to the binary of the CLI: bin/php and sbin/php-fpm, with the version in the name on Debian and Ubuntu
        $path = \dirname(\PHP_BINDIR) . '/sbin/php-fpm';
        foreach ([$path . \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION, $path] as $binary) {
            if (is_executable($binary)) {
                return new FpmPool($binary, $processManager, self::MAX_CHILDREN);
            }
        }

        self::phpFpmUnavailable('PHP-FPM is not installed');
    }

    /**
     * Fails when PHP-FPM is required (REQUIRE_PHP_FPM set, as in CI and Docker), skips the test otherwise.
     */
    private static function phpFpmUnavailable(string $message): never
    {
        if (getenv('REQUIRE_PHP_FPM') !== false && getenv('REQUIRE_PHP_FPM') !== '') {
            self::fail($message);
        }

        self::markTestSkipped($message);
    }

    private function sendCall(int $reserve, bool $exhaustsMemory = false): FpmRequest
    {
        \assert($this->pool !== null);

        return $this->pool->send(\dirname(__DIR__, 2) . '/Fixtures/Fpm/call.php', [
            'QUOTA' => (string) self::QUOTA,
            'RESERVE' => (string) $reserve,
            'MAX_CHILDREN' => (string) self::MAX_CHILDREN,
            'HOLD_FILE' => $this->holdFile,
        ] + ($exhaustsMemory ? ['EXHAUSTS_MEMORY' => '1'] : []));
    }

    /**
     * @return array{string, int} how the call was decided (quota, burst or rejected), and the pid of its worker
     */
    private static function readDecision(FpmRequest $call): array
    {
        $line = $call->readLine();
        self::assertMatchesRegularExpression('/^(quota|burst|rejected) \d+$/', $line);
        [$decision, $pid] = explode(' ', $line);

        return [$decision, (int) $pid];
    }
}
