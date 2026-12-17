<?php

declare(strict_types=1);

namespace Phil\DevTools\Doctrine;

use JsonException;
use Phil\DevTools\Exception\InvalidDoctrineBaseline;

/**
 * The findings a baseline of Doctrine Doctor accepts, in the format `doctrine:doctor:analyze --generate-baseline`
 * writes and `--baseline` reads: a package keeps one for all its test kernels, the union of theirs.
 */
final readonly class DoctrineDoctorBaseline
{
    /**
     * @param array<string, array<string, mixed>> $findings the entries, by the ID of their finding
     */
    public function __construct(private array $findings = [])
    {
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new InvalidDoctrineBaseline('The baseline of Doctrine Doctor is not valid JSON: '.$jsonException->getMessage(), previous: $jsonException);
        }

        if (!\is_array($data) || !\is_array($data['findings'] ?? null)) {
            throw new InvalidDoctrineBaseline('The baseline of Doctrine Doctor holds no list of findings.');
        }

        $findings = [];

        foreach ($data['findings'] as $entry) {
            $id = \is_array($entry) ? $entry['id'] ?? null : null;

            if (!\is_array($entry) || !\is_string($id)) {
                throw new InvalidDoctrineBaseline('Each finding of a baseline of Doctrine Doctor has an ID.');
            }

            $findings[$id] = array_filter($entry, \is_string(...), \ARRAY_FILTER_USE_KEY);
        }

        return new self($findings);
    }

    /**
     * The findings of both baselines; a finding two kernels report once.
     */
    public function merge(self $other): self
    {
        return new self($this->findings + $other->findings);
    }

    public function count(): int
    {
        return \count($this->findings);
    }

    /**
     * The baseline as Doctrine Doctor writes it, sorted by file then ID, so that a run that finds the same things
     * leaves the file unchanged.
     */
    public function toJson(): string
    {
        $findings = $this->findings;
        uasort($findings, static fn (array $left, array $right): int => [self::file($left), $left['id']] <=> [self::file($right), $right['id']]);

        return json_encode(['doctrine_doctor_baseline' => 1, 'findings' => array_values($findings)], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @param array<string, mixed> $entry
     */
    private static function file(array $entry): string
    {
        return \is_string($entry['file'] ?? null) ? $entry['file'] : '';
    }
}
