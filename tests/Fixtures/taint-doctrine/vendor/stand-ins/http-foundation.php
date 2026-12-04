<?php

namespace Symfony\Component\HttpFoundation;

class ParameterBag
{
    public function get(string $key, mixed $default = null): mixed
    {
        return $default;
    }
}

final class InputBag extends ParameterBag
{
    public function getString(string $key, string $default = ''): string
    {
        return $default;
    }
}

class Request
{
    public InputBag $query;

    public function __construct()
    {
        $this->query = new InputBag();
    }

    public function toArray(): array
    {
        return [];
    }
}
