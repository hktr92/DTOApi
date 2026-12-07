<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiProperty;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Query DTO exercising the wire-name and constraint mapping: #[SerializedName]
 * renames `perPage` to `per_page`, each validator attribute lands as a schema
 * keyword, and #[DtoApiProperty(required:)] overrides the defaulted rule.
 */
final readonly class FilteredThingsQuery
{
    public function __construct(
        #[SerializedName('per_page')]
        #[Range(min: 1, max: 1000)]
        public int $perPage = 50,

        #[Length(max: 255)]
        public ?string $term = null,

        // Positive (minimum: 1) + Range (5..10) combine to the tightest bound.
        #[Positive]
        #[Range(min: 5, max: 10)]
        public int $score = 5,

        #[GreaterThan(0)]
        public float $threshold = 0.5,

        #[Count(max: 50)]
        public array $tags = [],

        #[Choice(choices: ['a', 'b'])]
        public string $mode = 'a',

        // Choice must not override the enum a backed enum already supplies.
        #[Choice(choices: ['asc'])]
        public SortDir $orderDir = SortDir::Desc,

        #[DtoApiProperty(required: true)]
        public int $limit = 25,
    ) {}
}
