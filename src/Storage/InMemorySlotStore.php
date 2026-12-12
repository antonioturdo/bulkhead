<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Storage;

use Zeusi\Bulkhead\Clock\ClockInterface;
use Zeusi\Bulkhead\Clock\SystemClock;

/**
 * Slots held in the memory of the current process: for tests, or for a single process.
 */
final class InMemorySlotStore implements SlotStoreInterface
{
    /** @var array<string, array<int, array{token: int, expiresAt: int}>> */
    private array $leases = [];

    private int $lastToken = 0;

    public function __construct(
        private readonly ClockInterface $clock = new SystemClock(),
    ) {}

    public function tryAcquire(string $resource, int $slots, int $leaseMs): ?SlotLease
    {
        $currentTime = $this->clock->getCurrentTime();

        for ($slot = 0; $slot < $slots; ++$slot) {
            $heldLease = $this->leases[$resource][$slot] ?? null;
            if ($heldLease !== null && $heldLease['expiresAt'] > $currentTime) {
                continue;
            }

            $token = ++$this->lastToken;
            $this->leases[$resource][$slot] = ['token' => $token, 'expiresAt' => $currentTime + $leaseMs];

            return new SlotLease($resource, $slot, $token);
        }

        return null;
    }

    public function release(SlotLease $lease): void
    {
        if (($this->leases[$lease->resource][$lease->slot]['token'] ?? null) === $lease->token) {
            unset($this->leases[$lease->resource][$lease->slot]);
        }
    }
}
