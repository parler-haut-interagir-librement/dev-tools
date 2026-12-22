<?php

namespace App;

/**
 * @Groups({"admin"})
 */
final class Resource
{
    /**
     * @Groups({"read"})
     */
    public function name(): string
    {
        return '';
    }
}

new class {
    /**
     * @Groups({"read"})
     */
    public function name(): string
    {
        return '';
    }
};

?>
