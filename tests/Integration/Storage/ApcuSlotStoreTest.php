<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Integration\Storage;

use Zeusi\Bulkhead\Storage\ApcuSlotStore;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;
use Zeusi\Bulkhead\Tests\Fixtures\FakeClock;
use Zeusi\Bulkhead\Tests\Fixtures\SlotStoreContractTestCase;

final class ApcuSlotStoreTest extends SlotStoreContractTestCase
{
    protected function createStore(FakeClock $clock): SlotStoreInterface
    {
        if (!\extension_loaded('apcu') || !apcu_enabled()) {
            self::backendUnavailable('APCu is not available (the extension and apc.enable_cli=1 are needed)');
        }

        apcu_clear_cache();

        return new ApcuSlotStore('test:', $clock);
    }

    protected function createStoreForProcess(): SlotStoreInterface
    {
        // forked processes share the APCu memory
        return new ApcuSlotStore('test:');
    }
}
