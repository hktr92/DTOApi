<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

final class PlainController
{
    public function __invoke(): array
    {
        return [];
    }
}
