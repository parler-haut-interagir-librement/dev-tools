<?php

namespace App\Tests\Benchmark;

/**
 * Not an annotation: see @Revs(10) in the text.
 *
 * @OutputTimeUnit("milliseconds")
 */
final class UnequalBench
{
    /**
     * @Revs({1, 8, 64})
     * @Iterations(-1)
     * @Groups()
     * @BeforeMethods(self::SETUP)
     * @Reversed(3)
     */
    public function benchFirst(): void
    {
    }
}

?>
