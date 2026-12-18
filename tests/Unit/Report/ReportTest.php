<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Report;

use Phil\DevTools\Docs\Finding;
use Phil\DevTools\Exception\UnsupportedFormat;
use Phil\DevTools\Report\Report;
use Phil\DevTools\Report\Severity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversClass(Report::class)]
final class ReportTest extends TestCase
{
    public function testTextIsTheDefaultAndWritesNoDocument(): void
    {
        $output = new BufferedOutput();
        $report = Report::open('check-docs', $this->input([]), $output);
        $report->add(Severity::Error, 'rule', 'message');

        self::assertFalse($report->isJson());
        self::assertSame($output, $report->text);
        self::assertSame(1, $report->close(1));
        self::assertSame('', $output->fetch());
    }

    public function testJsonWritesOneObjectPerFindingAndASummary(): void
    {
        $output = new BufferedOutput(OutputInterface::VERBOSITY_QUIET);
        $report = Report::open('check-docs', $this->input(['--format' => 'json']), $output);
        $report->text->writeln('Never in the document.');
        $report->add(Severity::Error, 'broken-link', 'See <info>here</info>', 'phil/cards', 'README.md', 3);
        $report->add(Severity::Warning, 'config-convention', 'A warning');
        $report->addFinding('phil/dice', new Finding('missing-file', 'SECURITY.md', null, 'every package has it'), Severity::Notice);
        $report->addFinding('phil/dice', new Finding('late', 'doc/fr/a.md', 2, 'late'));
        $report->summarize('catalogs', 4);

        self::assertTrue($report->isJson());
        self::assertInstanceOf(NullOutput::class, $report->text);
        self::assertSame(1, $report->close(1));
        $document = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertIsArray($document['summary']);
        self::assertIsFloat($document['summary']['duration_seconds']);
        self::assertGreaterThanOrEqual(0, $document['summary']['duration_seconds']);
        unset($document['summary']['duration_seconds']);
        self::assertSame([
            'command' => 'check-docs',
            'exit_code' => 1,
            'findings' => [
                ['package' => 'phil/cards', 'file' => 'README.md', 'line' => 3, 'rule' => 'broken-link', 'severity' => 'error', 'message' => 'See <info>here</info>'],
                ['package' => null, 'file' => null, 'line' => null, 'rule' => 'config-convention', 'severity' => 'warning', 'message' => 'A warning'],
                ['package' => 'phil/dice', 'file' => 'SECURITY.md', 'line' => null, 'rule' => 'missing-file', 'severity' => 'notice', 'message' => 'every package has it'],
                ['package' => 'phil/dice', 'file' => 'doc/fr/a.md', 'line' => 2, 'rule' => 'late', 'severity' => 'error', 'message' => 'late'],
            ],
            'summary' => ['findings' => 4, 'errors' => 2, 'warnings' => 1, 'notices' => 1, 'catalogs' => 4],
        ], $document);
    }

    public function testTheDocumentIsPrettyAndKeepsSlashesAndAccents(): void
    {
        $output = new BufferedOutput();
        $report = Report::open('audit', $this->input(['--format' => 'json']), $output);
        $report->add(Severity::Error, 'r', 'Clé à https://ph-il.ca/a');
        $report->summarize('ratio', 2.0);

        self::assertSame(0, $report->close(0));
        $json = $output->fetch();
        self::assertStringContainsString("\n    \"command\": \"audit\",\n", $json);
        self::assertStringContainsString('"message": "Clé à https://ph-il.ca/a"', $json);
        self::assertStringContainsString('"ratio": 2.0', $json);
        self::assertStringEndsWith("}\n", $json);
    }

    public function testTheDurationIsInSecondsSinceTheReportOpened(): void
    {
        $output = new BufferedOutput();
        $report = Report::open('bc', $this->input(['--format' => 'json']), $output);
        usleep(20_000);
        $report->close(0);
        $document = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($document);
        self::assertIsArray($document['summary']);
        self::assertIsFloat($document['summary']['duration_seconds']);
        self::assertGreaterThanOrEqual(0.02, $document['summary']['duration_seconds']);
        self::assertLessThan(0.9, $document['summary']['duration_seconds']);
    }

    public function testAnEmptyReportCountsNothing(): void
    {
        $output = new BufferedOutput();
        Report::open('bc', $this->input(['--format' => 'json']), $output)->close(0);
        $document = json_decode($output->fetch(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($document);
        self::assertSame([], $document['findings']);
        self::assertIsArray($document['summary']);
        self::assertSame([0, 0, 0, 0], [$document['summary']['findings'], $document['summary']['errors'], $document['summary']['warnings'], $document['summary']['notices']]);
    }

    public function testAnotherFormatIsRefused(): void
    {
        $this->expectException(UnsupportedFormat::class);
        $this->expectExceptionMessageIsOrContains('--format takes text or json, not xml.');

        Report::open('audit', $this->input(['--format' => 'xml']), new BufferedOutput());
    }

    public function testAFormatThatIsNoStringIsRefused(): void
    {
        $input = $this->input([]);
        $input->setOption('format', ['json']);

        $this->expectException(UnsupportedFormat::class);
        $this->expectExceptionMessageIsOrContains('--format takes text or json, not array.');

        Report::open('audit', $input, new BufferedOutput());
    }

    /**
     * @param array<string, string> $parameters
     */
    private function input(array $parameters): ArrayInput
    {
        return new ArrayInput($parameters, new InputDefinition([new InputOption('format', null, InputOption::VALUE_REQUIRED, '', 'text')]));
    }
}
