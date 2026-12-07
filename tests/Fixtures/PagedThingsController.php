<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiOperation;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;

final class PagedThingsController
{
    #[DtoApiOperation(summary: 'Paged things', tag: 'Test')]
    public function __invoke(
        #[MapQueryString] PagedThingsQuery $query = new PagedThingsQuery(),
    ): array {
        return [];
    }
}
