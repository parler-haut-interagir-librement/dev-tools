<?php

declare(strict_types=1);

namespace Phil\DevTools\Exception;

use UnexpectedValueException;

/**
 * A baseline of Doctrine Doctor that is not the JSON object `doctrine:doctor:analyze --generate-baseline` writes.
 */
final class InvalidDoctrineBaseline extends UnexpectedValueException implements DevToolsException
{
}
