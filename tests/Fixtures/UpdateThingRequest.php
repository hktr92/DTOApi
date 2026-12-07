<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiProperty;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Body DTO for the wire-name precedence: #[DtoApiProperty(serializedName:)]
 * wins over Symfony's #[SerializedName], which wins over the PHP name.
 */
final class UpdateThingRequest
{
    public function __construct(
        #[DtoApiProperty]
        #[SerializedName('display_name')]
        public string $name = '',

        #[DtoApiProperty(serializedName: 'external_id')]
        #[SerializedName('internal_id')]
        public string $id = '',
    ) {}
}
