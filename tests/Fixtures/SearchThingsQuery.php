<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

/**
 * Second query DTO: `limit` clashes with ListThingsQuery::$limit so merge
 * order can be observed.
 */
final readonly class SearchThingsQuery
{
    public function __construct(
        public int $limit = 50,
        public string $sort = 'name',
    ) {}
}
