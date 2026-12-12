<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Storage;

use Zeusi\Bulkhead\Storage\InMemorySlotStore;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;
use Zeusi\Bulkhead\Tests\Fixtures\FakeClock;
use Zeusi\Bulkhead\Tests\Fixtures\SlotStoreContractTestCase;

final class InMemorySlotStoreTest extends SlotStoreContractTestCase
{
    protected function createStore(FakeClock $clock): SlotStoreInterface
    {
        return new InMemorySlotStore($clock);
    }
}
