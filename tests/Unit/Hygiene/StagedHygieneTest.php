<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Hygiene;

use Phil\DevTools\Hygiene\StagedHygiene;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The keys of these tests are put together at run time: whole, they would be found by the hooks and the secret
 * scanners of the repositories that hold this file.
 */
#[CoversClass(StagedHygiene::class)]
final class StagedHygieneTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function keys(): iterable
    {
        yield 'an RSA private key' => ['-----BEGIN RSA PRIVATE KEY-----', 'a private key'];
        yield 'a PKCS #8 private key' => ['$pem = "-----BEGIN PRIVATE KEY-----";', 'a private key'];
        yield 'an encrypted private key' => ['-----BEGIN ENCRYPTED PRIVATE KEY-----', 'a private key'];
        yield 'an OpenSSH private key' => ['-----BEGIN OPENSSH PRIVATE KEY-----', 'a private key'];
        yield 'a PGP private key' => ['-----BEGIN PGP PRIVATE KEY BLOCK-----', 'a private key'];
        yield 'an AWS access key' => ["'key' => 'AKIA".'IOSFODNN7EXAMPLE'."',", 'an AWS access key'];
        yield 'an AWS session key' => ['ASIAIOSFODNN7EXAMPLE', 'an AWS access key'];
        yield 'a GitHub token' => ['token=ghp_'.str_repeat('a1B2', 9), 'a GitHub token'];
        yield 'a GitHub app token' => ['ghs_'.str_repeat('Z', 36), 'a GitHub token'];
        yield 'a fine-grained GitHub token' => ['github_pat_'.str_repeat('A', 22).'_'.str_repeat('b', 59), 'a GitHub token'];
        yield 'a GitLab token' => ['glpat-'.str_repeat('x_-', 7), 'a GitLab token'];
        yield 'a Slack bot token' => ['xoxb-123456789012-abc', 'a Slack token'];
        yield 'a Slack webhook' => ['https://hooks.slack.com/services/T000/B000/abc', 'a Slack webhook'];
        yield 'a Stripe live secret key' => ['sk_live_'.str_repeat('4e', 12), 'a Stripe live key'];
        yield 'a Stripe live restricted key' => ['rk_live_'.str_repeat('4e', 12), 'a Stripe live key'];
        yield 'a Google API key' => ['AIza'.str_repeat('S-_y', 8).'abc', 'a Google API key'];
        yield 'an npm token' => ['npm_'.str_repeat('n0', 18), 'an npm token'];
        yield 'an OpenAI project key' => ['sk-proj-'.str_repeat('o', 20), 'an OpenAI or Anthropic key'];
        yield 'an Anthropic key' => ['sk-ant-api03-'.str_repeat('a', 20), 'an OpenAI or Anthropic key'];
    }

    #[DataProvider('keys')]
    public function testAKeyOnAnAddedLine(string $line, string $kind): void
    {
        self::assertSame(['src/Config.php:7: '.$kind.'.'], StagedHygiene::findings(['src/Config.php'], [], $this->patch('src/Config.php', 7, [$line])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordinaryLines(): iterable
    {
        yield 'a public key' => ['-----BEGIN PUBLIC KEY-----'];
        yield 'a certificate' => ['-----BEGIN CERTIFICATE-----'];
        yield 'a word that starts like a key' => ['$akiaCount = AKIA_COUNT;'];
        yield 'a GitHub token too short' => ['ghp_'.str_repeat('a', 35)];
        yield 'a GitHub token run into a word' => ['xghp_'.str_repeat('a', 36)];
        yield 'a Stripe test key' => ['sk_test_'.str_repeat('4e', 12)];
        yield 'a Stripe live key too short' => ['sk_live_'.str_repeat('4', 19)];
        yield 'an npm token too long' => ['npm_'.str_repeat('n', 37)];
        yield 'a Slack token too short' => ['xoxb-123456789'];
        yield 'an OpenAI key too short' => ['sk-proj-'.str_repeat('o', 19)];
        yield 'a heading underlined' => ['======='];
        yield 'eight angle brackets' => ['<<<<<<<<'];
        yield 'a marker inside a line' => ['$s = "<<<<<<< HEAD";'];
    }

    #[DataProvider('ordinaryLines')]
    public function testAnOrdinaryLine(string $line): void
    {
        self::assertSame([], StagedHygiene::findings(['src/Config.php'], [], $this->patch('src/Config.php', 1, [$line])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function conflictMarkers(): iterable
    {
        yield 'ours' => [str_repeat('<', 7).' HEAD'];
        yield 'theirs' => [str_repeat('>', 7).' b/r1-lot'];
        yield 'alone at the end of the line' => [str_repeat('<', 7)];
        yield 'before a carriage return' => [str_repeat('>', 7)."\r"];
    }

    /**
     * A conflict marker is refused under tests/ too: no fixture needs one at the start of a line.
     */
    #[DataProvider('conflictMarkers')]
    public function testAConflictMarker(string $line): void
    {
        self::assertSame(['tests/Unit/ATest.php:3: a conflict marker.'], StagedHygiene::findings(['tests/Unit/ATest.php'], [], $this->patch('tests/Unit/ATest.php', 3, [$line])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesOfSecrets(): iterable
    {
        yield 'the local values of .env' => ['.env.local'];
        yield 'the local values of one environment' => ['app/.env.prod.local'];
        yield 'their dump' => ['.env.local.php'];
        yield 'a certificate and its key' => ['config/jwt/private.pem'];
        yield 'a key' => ['server.key'];
        yield 'a key in capitals' => ['SERVER.KEY'];
        yield 'a PKCS #12 archive' => ['certificate.p12'];
        yield 'a PFX archive' => ['certificate.pfx'];
        yield 'an SSH key' => ['deploy/id_ed25519'];
        yield 'an RSA SSH key' => ['id_rsa'];
        yield 'a directory called tests deeper in the name' => ['src/contests/server.key'];
    }

    #[DataProvider('filesOfSecrets')]
    public function testAFileOfSecrets(string $file): void
    {
        self::assertSame([$file.': a file of secrets, refused outside tests/.'], StagedHygiene::findings([$file], [], ''));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordinaryFiles(): iterable
    {
        yield 'the defaults of .env' => ['.env.dist'];
        yield 'the values of the tests' => ['.env.test'];
        yield 'an SSH public key' => ['id_rsa.pub'];
        yield 'a file whose name ends like a key' => ['src/monkey'];
        yield 'a key file without a name' => ['.key'];
        yield 'a local file of another tool' => ['.php-cs-fixer.local'];
    }

    #[DataProvider('ordinaryFiles')]
    public function testAnOrdinaryFile(string $file): void
    {
        self::assertSame([], StagedHygiene::findings([$file], [$file], ''));
    }

    public function testANewEnvIsRefusedAndAModifiedOneKept(): void
    {
        self::assertSame(['.env: a new .env, refused outside tests/: secrets go in .env.local, which git ignores.'], StagedHygiene::findings(['.env'], ['.env'], ''));
        self::assertSame(['apps/site/.env: a new .env, refused outside tests/: secrets go in .env.local, which git ignores.'], StagedHygiene::findings(['apps/site/.env'], ['apps/site/.env'], ''));
        self::assertSame([], StagedHygiene::findings(['.env'], ['other/.env'], ''));
    }

    /**
     * The fixtures keep keys made for the tests, in files of their own or in the tests themselves.
     */
    public function testTheTestsKeepTheirKeys(): void
    {
        $patch = $this->patch('packages/saml-sp/tests/Fixtures/keys/sp.key', 1, ['-----BEGIN PRIVATE KEY-----'])
            .$this->patch('tests/Unit/JoseTest.php', 9, ['AKIAIOSFODNN7EXAMPLE']);

        self::assertSame([], StagedHygiene::findings(['packages/saml-sp/tests/Fixtures/keys/sp.key', 'tests/Unit/JoseTest.php', 'tests/.env'], ['tests/Unit/JoseTest.php', 'tests/.env'], $patch));
    }

    /**
     * The blocks of the patch follow the files in order: each finding is the file's own, each line numbered from its
     * hunk, the removed lines not counted.
     */
    public function testEachBlockIsItsFile(): void
    {
        $patch = "diff --git a/a.txt b/a.txt\nindex 1..2 100644\n--- a/a.txt\n+++ b/a.txt\n"
            ."@@ -2,0 +3,2 @@\n+one\n+AKIA".'IOSFODNN7EXAMPLE'."\n"
            ."@@ -10,2 +12,3 @@\n+note @@ -1 +90 @@\n-gone\n-".'AKIAIOSFODNN7EXAMPLE'."\n+".str_repeat('<', 7)." HEAD\n+fine\n"
            ."diff --git a/b.bin b/b.bin\nBinary files a/b.bin and b/b.bin differ\n"
            ."diff --git a/c.txt b/c.txt\nnew file mode 100644\n--- /dev/null\n+++ b/c.txt\n@@ -0,0 +1 @@\n+".str_repeat('>', 7)." theirs\n\\ No newline at end of file\n";

        self::assertSame(
            ['a.txt:4: an AWS access key.', 'a.txt:13: a conflict marker.', 'c.txt:1: a conflict marker.'],
            StagedHygiene::findings(['a.txt', 'b.bin', 'c.txt'], ['c.txt'], $patch),
        );
    }

    /**
     * Before its first hunk, a block's lines that start with a plus sign are its header: a file named like a key is
     * not read as an added line.
     */
    public function testTheHeaderIsNotAnAddedLine(): void
    {
        $file = 'AKIAIOSFODNN7EXAMPLE.txt';
        $patch = "diff --git a/{$file} b/{$file}\n--- a/{$file}\n+++ b/{$file}\n@@ -1 +1 @@\n-old\n+new\n";

        self::assertSame([], StagedHygiene::findings([$file], [], $patch));
    }

    /**
     * A deletion alone has no line to number: its hunk starts at the line before, 0 at the top of the file.
     */
    public function testAHunkThatOnlyRemoves(): void
    {
        $patch = "diff --git a/a.txt b/a.txt\n--- a/a.txt\n+++ b/a.txt\n@@ -1,2 +0,0 @@\n-one\n-two\n@@ -9 +7,0 @@\n-three\n";

        self::assertSame([], StagedHygiene::findings(['a.txt'], [], $patch));
    }

    /**
     * Found by the fuzz target: counted on from the largest integer, a line number became a float that PHP warns of.
     */
    public function testALineNumberTooLongIsNoHunk(): void
    {
        $patch = "diff --git a/a.txt b/a.txt\n@@ -1 +9223372036854775807 @@\n+".str_repeat('<', 7)."\n+".str_repeat('<', 7)."\n";

        self::assertSame([], StagedHygiene::findings(['a.txt'], [], $patch));
        self::assertSame(['a.txt:999999999999999999: a conflict marker.'], StagedHygiene::findings(['a.txt'], [], "diff --git a/a.txt b/a.txt\n@@ -1 +999999999999999999 @@\n+".str_repeat('<', 7)."\n"));
    }

    public function testAFileAndALineOfSecretsAreBothReported(): void
    {
        self::assertSame(
            ['.env.local: a file of secrets, refused outside tests/.', '.env.local:1: an AWS access key.'],
            StagedHygiene::findings(['.env.local'], ['.env.local'], $this->patch('.env.local', 1, ['AWS_KEY=AKIAIOSFODNN7EXAMPLE'])),
        );
    }

    public function testALineWithTwoKinds(): void
    {
        $line = 'AKIAIOSFODNN7EXAMPLE npm_'.str_repeat('n0', 18);

        self::assertSame(['a.txt:1: an AWS access key.', 'a.txt:1: an npm token.'], StagedHygiene::findings(['a.txt'], [], $this->patch('a.txt', 1, [$line])));
    }

    /**
     * @param list<string> $lines
     */
    private function patch(string $file, int $start, array $lines): string
    {
        return "diff --git a/{$file} b/{$file}\nindex 0000000..1111111 100644\n--- a/{$file}\n+++ b/{$file}\n"
            .\sprintf("@@ -%d,0 +%d,%d @@\n", $start - 1, $start, \count($lines))
            .implode('', array_map(static fn (string $line): string => '+'.$line."\n", $lines));
    }
}
