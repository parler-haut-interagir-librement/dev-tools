<?php

declare(strict_types=1);

namespace Phil\DevTools\Exception;

use RuntimeException;

/**
 * A column `utc:convert` leaves as it is: a name that is no plain identifier, a value that is no wall time, or values
 * no order converts in place.
 */
final class UtcConversionRefused extends RuntimeException implements DevToolsException
{
}
