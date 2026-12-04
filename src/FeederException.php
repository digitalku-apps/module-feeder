<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

use RuntimeException;

/**
 * Feeder answered with an error, or could not be reached ($connection = true:
 * the whole run stops). Messages never contain credentials or tokens.
 */
class FeederException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $connection = false)
    {
        parent::__construct($message);
    }
}
