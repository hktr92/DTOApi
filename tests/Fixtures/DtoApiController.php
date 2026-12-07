<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApi;
use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiOperation;

#[DtoApi(name: 'Things')]
final class DtoApiController
{
    #[DtoApiOperation(summary: 'Do a thing')]
    public function __invoke(): array
    {
        return [];
    }
}
