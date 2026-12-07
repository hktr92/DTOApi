<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Unit\OpenApi;

use LiquidRazor\DtoApiBundle\DependencyInjection\DtoApiExtension;
use LiquidRazor\DtoApiBundle\Lib\Response\ResponseMappingResolver;
use LiquidRazor\DtoApiBundle\OpenApi\OpenApiBuilder;
use LiquidRazor\DtoApiBundle\OpenApi\Schema\DtoSchemaFactory;
use LiquidRazor\DtoApiBundle\OpenApi\Schema\DtoSchemaRegistry;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\ViewThingController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

#[CoversClass(OpenApiBuilder::class)]
final class OpenApiBuilderDefaultResponsesTest extends TestCase
{
    /**
     * The extension's 422/500 fallbacks flow through ResponseMappingResolver into
     * every operation's responses; the problem DTOs must be documented under
     * application/problem+json, matching what ExceptionSubscriber emits.
     */
    public function testDefaultProblemResponsesEmitProblemJson(): void
    {
        $container = new ContainerBuilder();
        (new DtoApiExtension())->load([], $container);
        $defaults = $container->getParameter('liquidrazor_dto_api.default_responses');

        $collection = new RouteCollection();
        $collection->add('things.view', new Route('/things/{id}', ['_controller' => ViewThingController::class], [], [], '', [], ['GET']));

        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($collection);

        $factory = new DtoSchemaFactory();
        $builder = new OpenApiBuilder(
            $router,
            $factory,
            new DtoSchemaRegistry($factory),
            new ResponseMappingResolver($defaults),
        );

        $doc = json_decode(json_encode($builder->build()), true);
        $responses = $doc['paths']['/things/{id}']['get']['responses'];

        self::assertArrayHasKey('application/problem+json', $responses['422']['content']);
        self::assertArrayHasKey('application/problem+json', $responses['500']['content']);
        self::assertSame(
            ['$ref' => '#/components/schemas/ValidationErrorResponse'],
            $responses['422']['content']['application/problem+json']['schema'],
        );
        self::assertSame(
            ['$ref' => '#/components/schemas/ErrorResponse'],
            $responses['500']['content']['application/problem+json']['schema'],
        );
    }
}
