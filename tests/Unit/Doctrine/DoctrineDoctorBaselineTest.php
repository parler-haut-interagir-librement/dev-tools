<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Doctrine;

use JsonException;
use Phil\DevTools\Doctrine\DoctrineDoctorBaseline;
use Phil\DevTools\Exception\InvalidDoctrineBaseline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineDoctorBaseline::class)]
final class DoctrineDoctorBaselineTest extends TestCase
{
    public function testAnEmptyBaseline(): void
    {
        $baseline = new DoctrineDoctorBaseline();

        self::assertSame(0, $baseline->count());
        self::assertSame("{\n    \"doctrine_doctor_baseline\": 1,\n    \"findings\": []\n}\n", $baseline->toJson());
    }

    public function testTheUnionOfTwoBaselinesSortedByFileThenId(): void
    {
        $first = DoctrineDoctorBaseline::fromJson($this->json([
            ['id' => 'b2', 'severity' => 'warning', 'type' => 'security', 'title' => 'Root user', 'file' => null],
            ['id' => 'c3', 'severity' => 'info', 'type' => 'integrity', 'title' => 'Cascade', 'file' => 'src/Domain/Order.php'],
        ]));
        $second = DoctrineDoctorBaseline::fromJson($this->json([
            ['id' => 'a1', 'severity' => 'critical', 'type' => 'security', 'title' => 'Hardcoded credentials', 'file' => null],
            ['id' => 'b2', 'severity' => 'warning', 'type' => 'security', 'title' => 'Root user, again', 'file' => null],
            ['id' => 'a0', 'severity' => 'info', 'type' => 'integrity', 'title' => 'Cascade', 'file' => 'src/Domain/Order.php'],
        ]));

        $merged = $first->merge($second);

        self::assertSame(4, $merged->count());
        self::assertSame(<<<'JSON'
            {
                "doctrine_doctor_baseline": 1,
                "findings": [
                    {
                        "id": "a1",
                        "severity": "critical",
                        "type": "security",
                        "title": "Hardcoded credentials",
                        "file": null
                    },
                    {
                        "id": "b2",
                        "severity": "warning",
                        "type": "security",
                        "title": "Root user",
                        "file": null
                    },
                    {
                        "id": "a0",
                        "severity": "info",
                        "type": "integrity",
                        "title": "Cascade",
                        "file": "src/Domain/Order.php"
                    },
                    {
                        "id": "c3",
                        "severity": "info",
                        "type": "integrity",
                        "title": "Cascade",
                        "file": "src/Domain/Order.php"
                    }
                ]
            }

            JSON, $merged->toJson());
    }

    public function testTheTextIsWrittenAsIs(): void
    {
        $baseline = DoctrineDoctorBaseline::fromJson($this->json([['id' => 'é1', 'title' => 'Utilisateur « root »', 'file' => 'src/a/b.php']]));

        self::assertStringContainsString('"title": "Utilisateur « root »"', $baseline->toJson());
        self::assertStringContainsString('"file": "src/a/b.php"', $baseline->toJson());
    }

    public function testAKeyThatIsNotANameIsDropped(): void
    {
        $baseline = DoctrineDoctorBaseline::fromJson('{"findings": [{"id": "a1", "7": "seven", "title": "Cascade"}]}');

        self::assertSame("{\n    \"doctrine_doctor_baseline\": 1,\n    \"findings\": [\n        {\n            \"id\": \"a1\",\n            \"title\": \"Cascade\"\n        }\n    ]\n}\n", $baseline->toJson());
    }

    public function testAFileThatIsNotAStringSortsAsNone(): void
    {
        $baseline = DoctrineDoctorBaseline::fromJson($this->json([
            ['id' => 'b', 'file' => 'a.php'],
            ['id' => 'c', 'file' => 42],
            ['id' => 'a'],
        ]));

        $written = json_decode($baseline->toJson(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($written);
        self::assertIsArray($written['findings']);
        self::assertSame(['a', 'c', 'b'], array_column($written['findings'], 'id'));
    }

    #[DataProvider('invalidBaselines')]
    public function testAnInvalidBaseline(string $json, string $message): void
    {
        $this->expectException(InvalidDoctrineBaseline::class);
        $this->expectExceptionMessageIsOrContains($message);

        DoctrineDoctorBaseline::fromJson($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidBaselines(): iterable
    {
        yield 'not JSON' => ['{', 'The baseline of Doctrine Doctor is not valid JSON: Syntax error'];
        yield 'not an object' => ['"findings"', 'The baseline of Doctrine Doctor holds no list of findings.'];
        yield 'no findings' => ['{"doctrine_doctor_baseline": 1}', 'The baseline of Doctrine Doctor holds no list of findings.'];
        yield 'findings that are not a list' => ['{"findings": "none"}', 'The baseline of Doctrine Doctor holds no list of findings.'];
        yield 'a finding that is not an object' => ['{"findings": ["a1"]}', 'Each finding of a baseline of Doctrine Doctor has an ID.'];
        yield 'a finding without an ID' => ['{"findings": [{"title": "Cascade"}]}', 'Each finding of a baseline of Doctrine Doctor has an ID.'];
        yield 'an ID that is not a string' => ['{"findings": [{"id": 7}]}', 'Each finding of a baseline of Doctrine Doctor has an ID.'];
    }

    public function testTheJsonErrorIsKept(): void
    {
        try {
            DoctrineDoctorBaseline::fromJson('{');
            self::fail('The baseline is not valid JSON.');
        } catch (InvalidDoctrineBaseline $invalidDoctrineBaseline) {
            self::assertInstanceOf(JsonException::class, $invalidDoctrineBaseline->getPrevious());
        }
    }

    /**
     * @param list<array<string, mixed>> $findings
     */
    private function json(array $findings): string
    {
        return json_encode(['doctrine_doctor_baseline' => 1, 'findings' => $findings], \JSON_THROW_ON_ERROR);
    }
}
