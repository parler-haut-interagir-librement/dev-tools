<?php

declare(strict_types=1);

namespace Phil\DevTools\Report;

use Phil\DevTools\Docs\Finding;
use Phil\DevTools\Exception\UnsupportedFormat;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What a command found, written as text by default, or with `--format=json` as one JSON document: one object per
 * finding — package, file, line, rule, severity, message — and a summary. The exit code is the same in both formats.
 *
 * In JSON, the text the command writes goes to `$text`, a null output: the standard output holds the document alone.
 */
final class Report
{
    public const string OPTION = 'format';

    /** @var list<array{package: string|null, file: string|null, line: int|null, rule: string, severity: string, message: string}> */
    private array $findings = [];

    /** @var array<string, mixed> */
    private array $summary = [];

    private function __construct(
        private readonly string $command,
        private readonly ?OutputInterface $json,
        public readonly OutputInterface $text,
        private readonly int|float $started,
    ) {
    }

    public static function open(string $command, InputInterface $input, OutputInterface $output): self
    {
        $format = $input->getOption(self::OPTION);

        return match ($format) {
            'text' => new self($command, null, $output, hrtime(true)),
            'json' => new self($command, $output, new NullOutput(), hrtime(true)),
            default => throw new UnsupportedFormat(\sprintf('--format takes text or json, not %s.', \is_string($format) ? $format : get_debug_type($format))),
        };
    }

    public function isJson(): bool
    {
        return $this->json instanceof OutputInterface;
    }

    public function add(Severity $severity, string $rule, string $message, ?string $package = null, ?string $file = null, ?int $line = null): void
    {
        $this->findings[] = ['package' => $package, 'file' => $file, 'line' => $line, 'rule' => $rule, 'severity' => $severity->value, 'message' => $message];
    }

    public function addFinding(?string $package, Finding $finding, Severity $severity = Severity::Error): void
    {
        $this->add($severity, $finding->code, $finding->detail, $package, $finding->file, $finding->line);
    }

    /**
     * A value of the summary besides the counts and the duration, which the report keeps itself.
     */
    public function summarize(string $key, mixed $value): void
    {
        $this->summary[$key] = $value;
    }

    /**
     * Writes the JSON document, in that format, and returns the exit code unchanged.
     */
    public function close(int $exitCode): int
    {
        if (!$this->json instanceof OutputInterface) {
            return $exitCode;
        }

        $counts = array_count_values(array_column($this->findings, 'severity'));
        $document = [
            'command' => $this->command,
            'exit_code' => $exitCode,
            'findings' => $this->findings,
            'summary' => [
                'findings' => \count($this->findings),
                'errors' => $counts[Severity::Error->value] ?? 0,
                'warnings' => $counts[Severity::Warning->value] ?? 0,
                'notices' => $counts[Severity::Notice->value] ?? 0,
                'duration_seconds' => round((hrtime(true) - $this->started) / 1e9, 3),
                ...$this->summary,
            ],
        ];
        // Raw, so that a message holding <tag> is never read as a style; quiet, so that -q keeps the document.
        $this->json->writeln(json_encode($document, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);

        return $exitCode;
    }
}
