<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Storage;

use Zeusi\Bulkhead\Clock\ClockInterface;
use Zeusi\Bulkhead\Clock\SystemClock;
use Zeusi\Bulkhead\Exception\LogicException;
use Zeusi\Bulkhead\Exception\StorageException;

/**
 * Slots in APCu, one key per slot, taken and released with apcu_cas() and no lock.
 *
 * A slot holds 0 when free, or the token of its owner: the expiry of the lease, in milliseconds since 2025, followed by
 * the 22 bits of the process ID. A slot is taken by replacing a free or expired value, and released by replacing the
 * token of its owner with 0, so that a release never frees a slot taken by another call after its lease expired.
 * Expiries are computed here, not with the TTL of APCu, which counts whole seconds, depends on apc.use_request_time, and
 * is kept by apcu_cas() from the value it replaces.
 *
 * Slots are shared by the processes of a single PHP master process, so every server has its own, and a CLI process has
 * its own memory. The pools of one PHP-FPM master share the same slots too, unless each has its own prefix. Clearing
 * the cache, or a restart, frees every slot. Requires 64-bit PHP.
 *
 * The slots still held when a request ends are released by a shutdown function, which also runs after a fatal error,
 * when destructors do not. The slots of a killed process go to the calls that find no other free slot, when the posix
 * extension can tell that the process is gone; otherwise they are free again only when their lease expires.
 */
final class ApcuSlotStore implements SlotStoreInterface
{
    // 2025-01-01 in milliseconds: counting from 1970, expiries would exceed their 41 bits in 2039 instead of 2094
    private const int EPOCH = 1_735_689_600_000;

    // the highest process ID on Linux takes 22 bits
    private const int PROCESS_ID_BITS = 22;

    // "no such process", the same number on every POSIX system: the posix extension has no constant for it
    private const int ESRCH = 3;

    /** @var \SplObjectStorage<SlotLease, null> */
    private readonly \SplObjectStorage $heldLeases;
    private bool $isShutdownFunctionRegistered = false;

    /**
     * @param string $prefix prepended to every key, to separate applications and PHP-FPM pools sharing the cache
     */
    public function __construct(
        private readonly string $prefix = '',
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        if (!\extension_loaded('apcu')) {
            throw new LogicException('The APCu slot store requires the apcu extension');
        }

        if (\PHP_INT_SIZE < 8) {
            throw new LogicException('The APCu slot store requires 64-bit PHP');
        }

        $this->heldLeases = new \SplObjectStorage();
    }

    public function tryAcquire(string $resource, int $slots, int $leaseMs): ?SlotLease
    {
        $keys = $this->buildKeys($resource, $slots);

        // a second round only when a race was lost: a slot may have been freed after it was skipped
        for ($round = 0; $round < 2; ++$round) {
            [$lease, $isRaceLost] = $this->tryAcquireInRound($resource, $keys, $leaseMs);
            if ($lease !== null) {
                $this->releaseOnShutdown($lease);
            }

            if ($lease !== null || !$isRaceLost) {
                return $lease;
            }
        }

        return null;
    }

    /**
     * @param positive-int $slots
     *
     * @return non-empty-list<string>
     */
    private function buildKeys(string $resource, int $slots): array
    {
        $keys = [];
        for ($slot = 0; $slot < $slots; ++$slot) {
            $keys[] = $this->buildKey($resource, $slot);
        }

        return $keys;
    }

    /**
     * @param non-empty-list<string> $keys
     *
     * @return array{?SlotLease, bool} the lease, and whether another call took a slot found free
     */
    private function tryAcquireInRound(string $resource, array $keys, int $leaseMs): array
    {
        $storedValues = $this->fetchValues($keys);
        $currentTime = $this->clock->getCurrentTime();
        $token = (($currentTime + $leaseMs - self::EPOCH) << self::PROCESS_ID_BITS) | (int) getmypid();
        $slotCount = \count($keys);
        $firstSlot = random_int(0, $slotCount - 1);
        $isRaceLost = false;

        // starting from a random slot spreads concurrent calls over the slots
        for ($offset = 0; $offset < $slotCount; ++$offset) {
            $slot = ($firstSlot + $offset) % $slotCount;
            $key = $keys[$slot];

            if (!\array_key_exists($key, $storedValues)) {
                if (apcu_add($key, $token)) {
                    return [new SlotLease($resource, $slot, $token), false];
                }

                $isRaceLost = true;

                continue;
            }

            $storedValue = $storedValues[$key];
            if (!\is_int($storedValue) || !$this->isFree($storedValue, $currentTime)) {
                continue;
            }

            if (apcu_cas($key, $storedValue, $token)) {
                return [new SlotLease($resource, $slot, $token), false];
            }

            $isRaceLost = true;
        }

        [$lease, $isDeadOwnerRaceLost] = $this->tryTakeFromDeadOwner($resource, $keys, $storedValues, $token);

        return [$lease, $isRaceLost || $isDeadOwnerRaceLost];
    }

    /**
     * @param non-empty-list<string> $keys
     *
     * @return array<string, mixed>
     */
    private function fetchValues(array $keys): array
    {
        // a disabled APCu fetches an empty array, which looks like free slots
        if (!apcu_enabled()) {
            throw new StorageException('APCu is not enabled (apc.enable_cli is needed in CLI)');
        }

        $storedValues = apcu_fetch($keys);
        if (!\is_array($storedValues)) {
            throw new StorageException('Failed to fetch the slots from APCu');
        }

        return $storedValues;
    }

    private function isFree(int $storedValue, int $currentTime): bool
    {
        return $storedValue === 0 || ($storedValue >> self::PROCESS_ID_BITS) + self::EPOCH <= $currentTime;
    }

    /**
     * @param non-empty-list<string> $keys
     * @param array<string, mixed>   $storedValues
     *
     * @return array{?SlotLease, bool} the lease, and whether another call took a slot of a dead process first
     */
    private function tryTakeFromDeadOwner(string $resource, array $keys, array $storedValues, int $token): array
    {
        // missing without the posix extension, or when disabled
        if (!\function_exists('posix_kill')) {
            return [null, false];
        }

        $isRaceLost = false;
        foreach ($keys as $slot => $key) {
            $storedValue = $storedValues[$key] ?? null;
            if (!\is_int($storedValue) || !$this->isOwnerDead($storedValue)) {
                continue;
            }

            if (apcu_cas($key, $storedValue, $token)) {
                return [new SlotLease($resource, $slot, $token), false];
            }

            $isRaceLost = true;
        }

        return [null, $isRaceLost];
    }

    private function isOwnerDead(int $storedValue): bool
    {
        $processId = $storedValue & ((1 << self::PROCESS_ID_BITS) - 1);

        // signal 0 only checks the process; it also fails for a living process of another user, with another error
        return !posix_kill($processId, 0) && posix_get_last_error() === self::ESRCH;
    }

    private function releaseOnShutdown(SlotLease $lease): void
    {
        $this->heldLeases[$lease] = null;

        // once per store: in a long-running process, a function for each call would pile up
        if (!$this->isShutdownFunctionRegistered) {
            register_shutdown_function($this->releaseHeldLeases(...));
            $this->isShutdownFunctionRegistered = true;
        }
    }

    private function releaseHeldLeases(): void
    {
        // a copy, as releasing a lease removes it
        foreach (iterator_to_array($this->heldLeases, false) as $lease) {
            $this->release($lease);
        }
    }

    public function release(SlotLease $lease): void
    {
        unset($this->heldLeases[$lease]);

        if (!apcu_enabled()) {
            throw new StorageException('APCu is not enabled (apc.enable_cli is needed in CLI)');
        }

        // fails, as wanted, when the slot is no longer held by this lease
        apcu_cas($this->buildKey($lease->resource, $lease->slot), $lease->token, 0);
    }

    private function buildKey(string $resource, int $slot): string
    {
        return \sprintf('%sbulkhead:v1:%s:%d', $this->prefix, $resource, $slot);
    }
}
