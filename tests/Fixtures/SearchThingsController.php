<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiOperation;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;

final class SearchThingsController
{
    #[DtoApiOperation(summary: 'Search things', tag: 'Test')]
    public function __invoke(
        #[MapQueryString] FilteredThingsQuery $filter = new FilteredThingsQuery(),
        #[MapQueryParameter] int $page = 1,
        #[MapQueryParameter(name: 'q')] ?string $search = null,
    ): array {
        return [];
    }
}
