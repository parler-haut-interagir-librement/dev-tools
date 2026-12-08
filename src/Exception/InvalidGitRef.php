<?php

declare(strict_types=1);

namespace Phil\DevTools\Exception;

use InvalidArgumentException;

/**
 * A base ref git would read as one of its options.
 */
final class InvalidGitRef extends InvalidArgumentException implements DevToolsException
{
}
