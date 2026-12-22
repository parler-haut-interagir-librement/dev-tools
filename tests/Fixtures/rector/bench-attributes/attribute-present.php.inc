<?php

namespace App\Tests\Benchmark;

use Phil\Bench\Attribute\Revs;

final class PresentBench
{
    /**
     * @Revs(1000)
     */
    #[Revs(50)]
    public function benchFirst(): void
    {
    }
}

?>
-----
<?php

namespace App\Tests\Benchmark;

use Phil\Bench\Attribute\Revs;

final class PresentBench
{
    #[Revs(50)]
    public function benchFirst(): void
    {
    }
}

?>
