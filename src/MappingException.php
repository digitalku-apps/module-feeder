<?php

declare(strict_types=1);

namespace Digitalku\Modules\Feeder;

use RuntimeException;

/** Local data cannot be mapped to the Feeder format (missing field, dependency not synced yet). */
class MappingException extends RuntimeException {}
