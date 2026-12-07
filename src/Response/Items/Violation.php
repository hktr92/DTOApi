<?php

namespace LiquidRazor\DtoApiBundle\Response\Items;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiProperty;
use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiResponseItem;

#[DtoApiResponseItem(
    name: 'Violation',
    description: 'A single field-level constraint violation'
)]
final readonly class Violation
{
    public function __construct(
        #[DtoApiProperty(
            name: 'propertyPath',
            description: 'The property path that failed validation',
            type: 'string',
            example: 'age'
        )]
        public string $propertyPath,

        #[DtoApiProperty(
            name: 'title',
            description: 'Human readable error message',
            type: 'string',
            example: 'This value should be less than or equal to 100.'
        )]
        public string $title,

        #[DtoApiProperty(
            name: 'template',
            description: 'Message template with placeholders',
            type: 'string',
            example: 'This value should be less than or equal to {{ compared_value }}.'
        )]
        public string $template = '',

        #[DtoApiProperty(
            name: 'parameters',
            description: 'Template placeholder values',
            type: 'object'
        )]
        public array $parameters = [],

        #[DtoApiProperty(
            name: 'type',
            description: 'Violation code exposed as a URI',
            type: 'string',
            nullable: true,
            example: 'urn:uuid:9ff3fdc4-b214-49db-8718-39c315e33d45'
        )]
        public ?string $type = null,
    ) {}
}
