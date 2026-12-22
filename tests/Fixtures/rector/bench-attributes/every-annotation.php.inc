<?php

namespace App\Tests\Benchmark;

/**
 * What the page costs.
 *
 * @Groups({"doctrine", "slow"})
 * @BeforeMethods("setUp")
 * @AfterMethods({"tearDown"})
 */
final class PageBench
{
    /**
     * The first page.
     *
     * @Revs(1000)
     * @Iterations(5)
     * @Warmup(2)
     *
     * @ParamProviders({"sizes", "caches"})
     *
     * @param array{size: int} $params
     */
    public function benchFirst(array $params): void
    {
    }

    /**
     * @Revs(10)
     */
    public function benchLast(): void
    {
    }

    /** @Revs(20) */
    public function benchOneLine(): void
    {
    }

    // Measured apart.
    /**
     * @ParamProviders({
     *     "sizes",
     *     "caches",
     * })
     */
    #[\NoDiscard]
    public function benchLists(): int
    {
        return 1;
    }

    /**
     * @Bench\Revs(30)
     * @\PhpBench\Attributes\Groups("fast")
     *
     * @return int what is left
     */
    public function benchQualified(): int
    {
        return 1;
    }
}

?>
-----
<?php

namespace App\Tests\Benchmark;

/**
 * What the page costs.
 */
#[\Phil\Bench\Attribute\Groups('doctrine', 'slow')]
#[\Phil\Bench\Attribute\BeforeMethods('setUp')]
#[\Phil\Bench\Attribute\AfterMethods('tearDown')]
final class PageBench
{
    /**
     * The first page.
     *
     * @param array{size: int} $params
     */
    #[\Phil\Bench\Attribute\Revs(1000)]
    #[\Phil\Bench\Attribute\Iterations(5)]
    #[\Phil\Bench\Attribute\Warmup(2)]
    #[\Phil\Bench\Attribute\ParamProviders('sizes', 'caches')]
    public function benchFirst(array $params): void
    {
    }

    #[\Phil\Bench\Attribute\Revs(10)]
    public function benchLast(): void
    {
    }

    #[\Phil\Bench\Attribute\Revs(20)]
    public function benchOneLine(): void
    {
    }

    // Measured apart.
    #[\NoDiscard]
    #[\Phil\Bench\Attribute\ParamProviders('sizes', 'caches')]
    public function benchLists(): int
    {
        return 1;
    }

    /**
     * @return int what is left
     */
    #[\Phil\Bench\Attribute\Revs(30)]
    #[\Phil\Bench\Attribute\Groups('fast')]
    public function benchQualified(): int
    {
        return 1;
    }
}

?>
