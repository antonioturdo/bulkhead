<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

/**
 * Status returned by the fpm_get_status() defined in fpm_get_status.php.
 */
final class FpmStatus
{
    /**
     * @var array<string, mixed>|false
     */
    public static array|false $status = false;
}
