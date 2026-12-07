<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiOperation;

final class CreateThingController
{
    #[DtoApiOperation(summary: 'Create a thing', request: CreateThingRequest::class)]
    public function create(CreateThingRequest $dto): array
    {
        return [];
    }
}
