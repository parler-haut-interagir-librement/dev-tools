<?php

declare(strict_types=1);

use Ergebnis\Differ;
use Ergebnis\Json\Json;
use Ergebnis\Json\Normalizer;
use Ergebnis\Json\Printer\Printer;

/*
 * Normalizes several composer.json in one PHP process, with the normalizer, the schema and the printer of
 * ergebnis/composer-normalize: its Composer plugin boots Composer for each file, about 0.65 s a file (question 4 of
 * round 107). Arguments: the autoloader of vendor-bin/composer-normalize, --check or --fix, then the files. Exits 1
 * when a file is invalid or, under --check, not normalized; under --fix, writes the normalized files.
 */

/** @var list<string> $argv */
[, $autoload, $mode] = $argv;
$files = array_slice($argv, 3);

require $autoload;

$fix = '--fix' === $mode;
$normalizer = new Normalizer\Vendor\Composer\ComposerJsonNormalizer(
    'file://'.realpath(dirname($autoload).'/ergebnis/composer-normalize/resource/schema.json'),
);
$printer = new Printer();
$differ = new Differ\MyersDiffer();
$indent = Normalizer\Format\Indent::fromSizeAndStyle(4, 'space');
$status = 0;

foreach ($files as $file) {
    try {
        $json = Json::fromFile($file);
        $format = Normalizer\Format\Format::fromJson($json)->withIndent($indent);
        $printed = $printer->print(
            json_encode($normalizer->normalize($json)->decoded(), $format->jsonEncodeOptions()->toInt() | JSON_THROW_ON_ERROR),
            $format->indent()->toString(),
            $format->newLine()->toString(),
        ).($format->hasFinalNewLine() ? $format->newLine()->toString() : '');
    } catch (Normalizer\Exception\OriginalInvalidAccordingToSchema|Normalizer\Exception\NormalizedInvalidAccordingToSchema $exception) {
        fwrite(STDERR, sprintf("%s does not match the schema of composer.json:\n- %s\n", $file, implode("\n- ", $exception->errors())));
        $status = 1;

        continue;
    } catch (Throwable $exception) {
        fwrite(STDERR, sprintf("%s: %s\n", $file, $exception->getMessage()));
        $status = 1;

        continue;
    }

    if ($printed === $json->encoded()) {
        echo $file, " is already normalized.\n";

        continue;
    }

    if ($fix) {
        file_put_contents($file, $printed);
        echo $file, " normalized.\n";

        continue;
    }

    $diff = $differ->diff(
        Differ\From::create(Differ\Label::fromString('original'), Differ\Text::fromString($json->encoded())),
        Differ\To::create(Differ\Label::fromString('normalized'), Differ\Text::fromString($printed)),
    );
    fwrite(STDERR, sprintf("%s is not normalized:\n%s\n", $file, $diff->toString()));
    $status = 1;
}

exit($status);
