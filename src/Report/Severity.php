<?php

declare(strict_types=1);

namespace Phil\DevTools\Report;

/**
 * How much a finding weighs: an error fails the command, a warning is reported without failing it, a notice says what
 * was left out or skipped.
 */
enum Severity: string
{
    case Error = 'error';
    case Warning = 'warning';
    case Notice = 'notice';
}
