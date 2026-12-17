<?php

declare(strict_types=1);

namespace Phil\DevTools\Exception;

use InvalidArgumentException;

/**
 * A directory given to write in that is, or leads, outside the root.
 */
final class DirectoryOutsideRoot extends InvalidArgumentException implements DevToolsException
{
}
