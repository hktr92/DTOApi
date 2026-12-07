<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiOperation;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;

/**
 * `#[MapQueryParameter(name: 'id')]` collides with the `{id}` path placeholder;
 * the path parameter must win.
 */
final class ThingVersionController
{
    #[DtoApiOperation(summary: 'View a thing version', tag: 'Test')]
    public function __invoke(
        int $id,
        #[MapQueryParameter(name: 'id')] int $version = 1,
    ): array {
        return [];
    }
}
