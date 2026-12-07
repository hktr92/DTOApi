<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Non-promoted query DTO shaped like a legacy PageRequest: the real inputs are
 * the declared properties, while `limit`/`offset` are constructor-only
 * aliases normalised into `perPage`/`page` — accepted, never documented.
 * Property attributes (#[SerializedName], constraints) must resolve on the
 * declared properties just like on promoted ones.
 */
final class PagedThingsQuery
{
    #[SerializedName('per_page')]
    #[Range(min: 1, max: 200)]
    public int $perPage;

    public int $page;

    public function __construct(
        int $page = 1,
        int $perPage = 25,
        ?int $limit = null,
        ?int $offset = null,
    ) {
        $this->perPage = $limit ?? $perPage;
        $this->page = $offset === null ? $page : intdiv($offset, max(1, $this->perPage)) + 1;
    }
}
