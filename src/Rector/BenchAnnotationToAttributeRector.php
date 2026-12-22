<?php

declare(strict_types=1);

namespace Phil\DevTools\Rector;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use Rector\Rector\AbstractRector;

/**
 * The annotations of PHPBench in the docblocks of a benchmark, a class named `*Bench`, become the attributes of
 * phil/bench, which refuses them. `BenchAnnotations` decides; this class only plugs it into Rector.
 */
final class BenchAnnotationToAttributeRector extends AbstractRector
{
    /**
     * @return list<class-string<Node>>
     */
    #[Override]
    public function getNodeTypes(): array
    {
        return [Class_::class];
    }

    #[Override]
    public function refactor(Node $node): ?Node
    {
        return $node instanceof Class_ && BenchAnnotations::convert($node) ? $node : null;
    }
}
