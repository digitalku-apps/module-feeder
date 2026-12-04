<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

/**
 * A local record to sync: id, a label for logs, a fingerprint of the data that
 * goes to Feeder (unchanged + already synced = skipped) and the model itself.
 */
final readonly class FeederRecord
{
    public function __construct(
        public string $id,
        public string $label,
        public string $hash,
        public mixed $model = null,
    ) {}

    /** @param  array<mixed>  $data */
    public static function hash(array $data): string
    {
        return hash('sha256', (string) json_encode($data));
    }
}
