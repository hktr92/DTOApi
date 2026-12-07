<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiOperation;

final class UpdateThingController
{
    #[DtoApiOperation(summary: 'Update a thing', request: UpdateThingRequest::class)]
    public function __invoke(UpdateThingRequest $dto): array
    {
        return [];
    }
}
