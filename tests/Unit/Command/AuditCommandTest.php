<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\AuditCommand;
use Phil\DevTools\Command\WorkspaceCommand;
use Phil\DevTools\Exception\WorkspaceNotFound;
use Phil\DevTools\Process\ProcessResult;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AuditCommand::class)]
#[CoversClass(WorkspaceCommand::class)]
final class AuditCommandTest extends CommandTestCase
{
    public function testTheComposerOfTheScript(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'audit', [new ProcessResult(1)]);

        self::assertSame(1, $this->withEnvironment('COMPOSER_BINARY', __FILE__, static fn (): int => $tester->execute([])));
        self::assertSame([\PHP_BINARY.' '.__FILE__.' audit --no-interaction --abandoned=report'], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[0]['directory']);
    }

    public function testAComposerOfTheScriptThatIsNoFileIsRefused(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'audit');

        $this->expectException(WorkspaceNotFound::class);
        $this->expectExceptionMessageIsOrContains('COMPOSER_BINARY names '.$root.', which is not a file.');

        $this->withEnvironment('COMPOSER_BINARY', $root, static fn (): int => $tester->execute([]));
    }

    public function testTheComposerOfThePath(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'audit');

        self::assertSame(0, $this->withEnvironment('COMPOSER_BINARY', '', static fn (): int => $tester->execute([])));
        self::assertSame(['composer audit --no-interaction --abandoned=report'], $this->runner->commands());
    }

    public function testTheGateCanBeTurnedOff(): void
    {
        $root = $this->package(['gates' => ['audit' => false]]);
        $tester = $this->tester($root, 'audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("The audit gate is turned off in phil-dev.php.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testTheAdvisoriesAndTheAbandonedPackagesAsJson(): void
    {
        $root = $this->package();
        $audit = [
            'advisories' => [
                'acme/lib' => [
                    ['advisoryId' => 'PKSA-1', 'packageName' => 'acme/lib', 'affectedVersions' => '<1.2', 'title' => 'XSS', 'cve' => 'CVE-2026-1', 'link' => 'https://example.com/1', 'severity' => 'high'],
                    ['advisoryId' => 'PKSA-2', 'title' => '', 'cve' => null],
                    'not an advisory',
                ],
                'acme/other' => 'not a list',
            ],
            'abandoned' => ['acme/old' => 'acme/new', 'acme/gone' => null],
        ];
        $tester = $this->tester($root, 'audit', [new ProcessResult(1, json_encode($audit, \JSON_THROW_ON_ERROR))]);

        self::assertSame(1, $this->withEnvironment('COMPOSER_BINARY', '', static fn (): int => $tester->execute(['--format' => 'json'])));
        self::assertSame(['composer audit --no-interaction --abandoned=report --format=json'], $this->runner->commands());
        self::assertTrue($this->runner->runs[0]['capture']);
        $document = self::document($tester->getDisplay());
        self::assertSame(1, $document['exit_code']);
        self::assertSame([
            ['package' => 'acme/lib', 'file' => null, 'line' => null, 'rule' => 'CVE-2026-1', 'severity' => 'error', 'message' => 'XSS (high; affected versions <1.2) https://example.com/1'],
            ['package' => 'acme/lib', 'file' => null, 'line' => null, 'rule' => 'PKSA-2', 'severity' => 'error', 'message' => 'An advisory (severity unknown; affected versions ?)'],
            ['package' => 'acme/lib', 'file' => null, 'line' => null, 'rule' => 'advisory', 'severity' => 'error', 'message' => 'An advisory (severity unknown; affected versions ?)'],
            ['package' => 'acme/old', 'file' => null, 'line' => null, 'rule' => 'abandoned', 'severity' => 'warning', 'message' => 'Abandoned: use acme/new.'],
            ['package' => 'acme/gone', 'file' => null, 'line' => null, 'rule' => 'abandoned', 'severity' => 'warning', 'message' => 'Abandoned, with no replacement.'],
        ], $document['findings']);
    }

    public function testACleanAuditAsJson(): void
    {
        $tester = $this->tester($this->package(), 'audit', [new ProcessResult(0, '{"advisories": [], "abandoned": []}')]);

        self::assertSame(0, $this->withEnvironment('COMPOSER_BINARY', '', static fn (): int => $tester->execute(['--format' => 'json'])));
        self::assertSame([], self::document($tester->getDisplay())['findings']);
    }

    public function testAnAuditWithoutJsonIsAFinding(): void
    {
        $tester = $this->tester($this->package(), 'audit', [new ProcessResult(2, 'Fatal')]);

        self::assertSame(2, $this->withEnvironment('COMPOSER_BINARY', '', static fn (): int => $tester->execute(['--format' => 'json'])));
        self::assertSame([['package' => null, 'file' => null, 'line' => null, 'rule' => 'audit-unreadable', 'severity' => 'error', 'message' => 'composer audit wrote no JSON.']], self::document($tester->getDisplay())['findings']);
    }

    public function testTheGateTurnedOffAsJson(): void
    {
        $tester = $this->tester($this->package(['gates' => ['audit' => false]]), 'audit');

        self::assertSame(0, $tester->execute(['--format' => 'json']));
        $document = self::document($tester->getDisplay());
        self::assertSame('off', $document['summary']['gate']);
        self::assertSame([], $this->runner->runs);
    }
}
