<?php

declare(strict_types=1);

use Zeusi\Bulkhead\Tests\Fixtures\FpmStatus;

/**
 * Stands in for the function PHP defines only under PHP-FPM: require it in a test running in a separate process.
 *
 * @return array<string, mixed>|false
 */
function fpm_get_status(): array|false
{
    return FpmStatus::$status;
}
