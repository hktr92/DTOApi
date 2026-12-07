<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiOperation;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;

final class MergeThingsQueryController
{
    #[DtoApiOperation(summary: 'List things with a merged query', tag: 'Test')]
    public function __invoke(
        #[MapQueryString] ListThingsQuery $list = new ListThingsQuery(),
        #[MapQueryString] SearchThingsQuery $search = new SearchThingsQuery(),
    ): array {
        return [];
    }
}
