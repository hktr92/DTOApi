<?php

namespace LiquidRazor\DtoApiBundle\Response;

use LiquidRazor\DtoApiBundle\Lib\Attributes\{DtoApiProperty, DtoApiResponse};
use LiquidRazor\DtoApiBundle\Response\Items\Violation;

#[DtoApiResponse(
    name: 'ValidationProblem',
    description: 'RFC 9457 problem details with the violations of a failed request DTO',
    status: 422,
    contentType: 'application/problem+json',
)]
final readonly class ValidationErrorResponse
{
    public function __construct(
        #[DtoApiProperty(
            name: 'type',
            description: 'URI reference identifying the problem type',
            type: 'string',
            example: 'https://symfony.com/errors/validation'
        )]
        public string $type = 'https://symfony.com/errors/validation',

        #[DtoApiProperty(
            name: 'title',
            description: 'Short human-readable summary of the problem type',
            type: 'string',
            example: 'Validation Failed'
        )]
        public string $title = 'Validation Failed',

        #[DtoApiProperty(
            name: 'status',
            description: 'HTTP status code',
            type: 'integer',
            example: 422
        )]
        public int $status = 422,

        #[DtoApiProperty(
            name: 'detail',
            description: 'One "propertyPath: message" line per violation',
            type: 'string',
            nullable: true,
            example: 'name: This value should not be blank.'
        )]
        public ?string $detail = null,

        #[DtoApiProperty(
            name: 'instance',
            description: 'URI of the request that produced the problem',
            type: 'string',
            nullable: true,
            example: '/things',
        )]
        public ?string $instance = null,

        #[DtoApiProperty(
            name: 'violations',
            description: 'List of field-level violations',
            type: 'array',
            itemsRef: Violation::class
        )]
        public array $violations = [],
    ) {}
}
