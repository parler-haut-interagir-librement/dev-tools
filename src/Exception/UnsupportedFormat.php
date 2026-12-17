<?php

declare(strict_types=1);

namespace Phil\DevTools\Exception;

use InvalidArgumentException;

/**
 * A `--format` other than `text` or `json`.
 */
final class UnsupportedFormat extends InvalidArgumentException implements DevToolsException
{
}
