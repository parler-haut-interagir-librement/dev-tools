<?php

declare(strict_types=1);

namespace Phil\DevTools\PhpStan;

use Override;
use Phil\DevTools\DevTools;
use PHPStan\PhpDoc\StubFilesExtension;

/**
 * The `literal-string` stub of the query builder and of the platforms of DBAL, under the switch `phil.sqlLiteral`: it
 * also asks for literal arguments, which a project that has not turned the switch on may not give. A project without DBAL gets none: PHPStan would report the classes the stub names as unknown.
 */
final readonly class DbalStubFiles implements StubFilesExtension
{
    /**
     * @param string $dbal the directory of doctrine/dbal in the project
     */
    public function __construct(private bool $sqlLiteral, private string $dbal)
    {
    }

    #[Override]
    public function getFiles(): array
    {
        return $this->sqlLiteral && is_dir($this->dbal) ? [DevTools::directory().'/resources/phpstan/dbal.stub'] : [];
    }
}
