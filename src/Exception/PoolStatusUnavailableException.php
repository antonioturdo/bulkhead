<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Exception;

/**
 * The current request is served by the runtime of the probe, but the status of its worker pool could not be read.
 */
final class PoolStatusUnavailableException extends \RuntimeException implements ExceptionInterface {}
