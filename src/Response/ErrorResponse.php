<?php

namespace LiquidRazor\DtoApiBundle\Response;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiProperty;
use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiResponse;

#[DtoApiResponse(
    name: 'Problem',
    description: 'RFC 9457 problem details for a failed request',
    status: 500,
    contentType: 'application/problem+json',
)]
final class ErrorResponse
{
    public function __construct(
        #[DtoApiProperty(
            name: 'type',
            description: 'URI reference identifying the problem type',
            type: 'string',
            example: 'about:blank',
        )]
        public string $type = 'about:blank',

        #[DtoApiProperty(
            name: 'title',
            description: 'Short human-readable summary of the problem type',
            type: 'string',
            example: 'Internal Server Error',
        )]
        public string $title = 'Internal Server Error',

        #[DtoApiProperty(
            name: 'status',
            description: 'HTTP status code',
            type: 'integer',
            example: 500,
        )]
        public int $status = 500,

        #[DtoApiProperty(
            name: 'detail',
            description: 'Human-readable explanation specific to this occurrence',
            type: 'string',
            nullable: true,
            example: 'Internal Server Error',
        )]
        public ?string $detail = null,

        #[DtoApiProperty(
            name: 'instance',
            description: 'URI of the request that produced the problem',
            type: 'string',
            nullable: true,
            example: '/things/7',
        )]
        public ?string $instance = null,
    ){}
}
