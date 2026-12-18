<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Report\Report;
use Phil\DevTools\Report\Severity;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'audit', description: 'Checks the installed packages against the security advisories', help: <<<'TXT'
    Runs composer audit on the root: every installed package, development ones included, against the
    advisories of Packagist; an abandoned package is reported without failing. A gate, turned off by the
    root's gates.audit: false.

    With --format=json, each advisory is an error and each abandoned package a warning, read from the JSON of
    composer audit; the exit code is still that of composer audit.
    TXT)]
final class AuditCommand extends WorkspaceCommand
{
    #[Override]
    protected function configure(): void
    {
        $this->addFormatOption();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->report($input, $output);

        if (!$this->gateIsOn('audit', $report->text)) {
            $report->summarize('gate', 'off');

            return $report->close(self::SUCCESS);
        }

        $command = [...$this->composer(), 'audit', '--no-interaction', '--abandoned=report'];

        if (!$report->isJson()) {
            return $this->runner->run($command, $this->workspace()->root->dir)->exitCode;
        }

        $result = $this->runner->capture([...$command, '--format=json'], $this->workspace()->root->dir);
        $this->readAudit($report, $result->output);

        return $report->close($result->exitCode);
    }

    /**
     * The advisories and the abandoned packages of the JSON of `composer audit`, which groups the advisories by package.
     */
    private function readAudit(Report $report, string $json): void
    {
        $audit = json_decode($json, true);

        if (!\is_array($audit)) {
            $report->add(Severity::Error, 'audit-unreadable', 'composer audit wrote no JSON.');
            $audit = [];
        }

        foreach (\is_array($audit['advisories'] ?? null) ? $audit['advisories'] : [] as $package => $advisories) {
            foreach (\is_array($advisories) ? $advisories : [] as $advisory) {
                $report->add(Severity::Error, $this->text($advisory, 'cve') ?? $this->text($advisory, 'advisoryId') ?? 'advisory', rtrim(\sprintf(
                    '%s (%s; affected versions %s) %s',
                    $this->text($advisory, 'title') ?? 'An advisory',
                    $this->text($advisory, 'severity') ?? 'severity unknown',
                    $this->text($advisory, 'affectedVersions') ?? '?',
                    $this->text($advisory, 'link') ?? '',
                )), (string) $package);
            }
        }

        foreach (\is_array($audit['abandoned'] ?? null) ? $audit['abandoned'] : [] as $package => $replacement) {
            $report->add(Severity::Warning, 'abandoned', \is_string($replacement) ? 'Abandoned: use '.$replacement.'.' : 'Abandoned, with no replacement.', (string) $package);
        }
    }

    private function text(mixed $advisory, string $key): ?string
    {
        $value = \is_array($advisory) ? $advisory[$key] ?? null : null;

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
