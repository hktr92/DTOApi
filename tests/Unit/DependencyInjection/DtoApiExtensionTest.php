<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Unit\DependencyInjection;

use LiquidRazor\DtoApiBundle\DependencyInjection\DtoApiExtension;
use LiquidRazor\DtoApiBundle\Response\ErrorResponse;
use LiquidRazor\DtoApiBundle\Response\ValidationErrorResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(DtoApiExtension::class)]
final class DtoApiExtensionTest extends TestCase
{
    public function testEmptyDefaultResponsesFallBackToProblemDtos(): void
    {
        $container = new ContainerBuilder();
        (new DtoApiExtension())->load([], $container);

        $defaults = $container->getParameter('liquidrazor_dto_api.default_responses');

        self::assertSame(
            ['class' => ValidationErrorResponse::class, 'contentType' => 'application/problem+json'],
            $defaults[422],
        );
        self::assertSame(
            ['class' => ErrorResponse::class, 'contentType' => 'application/problem+json'],
            $defaults[500],
        );
    }

    public function testConfiguredContentTypeIsKept(): void
    {
        $container = new ContainerBuilder();
        (new DtoApiExtension())->load([['default_responses' => [
            500 => ['class' => ErrorResponse::class, 'contentType' => 'application/json'],
        ]]], $container);

        $defaults = $container->getParameter('liquidrazor_dto_api.default_responses');

        self::assertSame('application/json', $defaults[500]['contentType']);
        self::assertArrayNotHasKey(422, $defaults);
    }

    public function testOperationIdDefaultsToRouteName(): void
    {
        $container = new ContainerBuilder();
        (new DtoApiExtension())->load([], $container);

        self::assertSame('route_name', $container->getParameter('liquidrazor_dto_api.operation_id'));
    }

    public function testOperationIdAcceptsMethodPath(): void
    {
        $container = new ContainerBuilder();
        (new DtoApiExtension())->load([['operation_id' => 'method_path']], $container);

        self::assertSame('method_path', $container->getParameter('liquidrazor_dto_api.operation_id'));
    }

    public function testOperationIdRejectsUnknownStyles(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        (new DtoApiExtension())->load([['operation_id' => 'camel']], new ContainerBuilder());
    }
}
