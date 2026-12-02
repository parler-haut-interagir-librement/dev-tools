<?php

declare(strict_types=1);

namespace Phil\DevTools\Exception;

use RuntimeException;

/**
 * A port a test cannot use: a variable that holds no port, or a host where the system gives none.
 */
final class InvalidPort extends RuntimeException implements DevToolsException
{
}
