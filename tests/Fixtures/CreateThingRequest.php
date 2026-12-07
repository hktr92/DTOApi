<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Fixtures;

use Symfony\Component\Validator\Constraints\NotBlank;

final class CreateThingRequest
{
    public function __construct(
        #[NotBlank]
        public string $name = '',
    ) {}
}
