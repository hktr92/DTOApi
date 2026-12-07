<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Unit\OpenApi;

use LiquidRazor\DtoApiBundle\Lib\Response\ResponseMappingResolver;
use LiquidRazor\DtoApiBundle\OpenApi\OpenApiBuilder;
use LiquidRazor\DtoApiBundle\OpenApi\Schema\DtoSchemaFactory;
use LiquidRazor\DtoApiBundle\OpenApi\Schema\DtoSchemaRegistry;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\ListThingsController;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\MergeThingsQueryController;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\PagedThingsController;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\SearchThingsController;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\ThingVersionController;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\UpdateThingController;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\ViewThingController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

#[CoversClass(OpenApiBuilder::class)]
final class OpenApiBuilderParametersTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function buildDocument(): array
    {
        $collection = new RouteCollection();
        $collection->add('view', new Route(
            '/things/{id}',
            ['_controller' => ViewThingController::class],
            ['id' => '\d+'],
            [],
            '',
            [],
            ['GET'],
        ));
        $collection->add('list', new Route(
            '/things',
            ['_controller' => ListThingsController::class],
            [],
            [],
            '',
            [],
            ['GET'],
        ));
        $collection->add('merge', new Route(
            '/merged',
            ['_controller' => MergeThingsQueryController::class],
            [],
            [],
            '',
            [],
            ['GET'],
        ));
        $collection->add('search', new Route(
            '/search',
            ['_controller' => SearchThingsController::class],
            [],
            [],
            '',
            [],
            ['GET'],
        ));
        $collection->add('paged', new Route(
            '/paged',
            ['_controller' => PagedThingsController::class],
            [],
            [],
            '',
            [],
            ['GET'],
        ));
        $collection->add('clash', new Route(
            '/clash/{id}',
            ['_controller' => ThingVersionController::class],
            [],
            [],
            '',
            [],
            ['GET'],
        ));
        $collection->add('update', new Route(
            '/things',
            ['_controller' => UpdateThingController::class],
            [],
            [],
            '',
            [],
            ['PUT'],
        ));

        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($collection);

        $factory = new DtoSchemaFactory();
        $builder = new OpenApiBuilder(
            $router,
            $factory,
            new DtoSchemaRegistry($factory),
            new ResponseMappingResolver([]),
        );

        // Normalise the mixed array/stdClass graph to plain arrays for assertions.
        return json_decode(json_encode($builder->build()), true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parameters(string $path, string $method = 'get'): array
    {
        return $this->buildDocument()['paths'][$path][$method]['parameters'] ?? [];
    }

    /**
     * @param list<array<string, mixed>> $parameters
     * @return array<string, array<string, mixed>>
     */
    private function byName(array $parameters): array
    {
        $byName = [];
        foreach ($parameters as $parameter) {
            $byName[$parameter['name']] = $parameter;
        }
        return $byName;
    }

    public function testPathPlaceholderBecomesIntegerPathParameter(): void
    {
        $parameters = $this->parameters('/things/{id}');

        self::assertCount(1, $parameters);
        self::assertSame('id', $parameters[0]['name']);
        self::assertSame('path', $parameters[0]['in']);
        self::assertTrue($parameters[0]['required']);
        // `\d+` requirement infers integer.
        self::assertSame('integer', $parameters[0]['schema']['type']);
    }

    public function testMapQueryStringDtoBecomesQueryParameters(): void
    {
        $byName = $this->byName($this->parameters('/things'));

        self::assertArrayHasKey('limit', $byName);
        self::assertSame('query', $byName['limit']['in']);
        self::assertSame('integer', $byName['limit']['schema']['type']);
        self::assertSame(25, $byName['limit']['schema']['default']);
        // Defaulted scalar → optional.
        self::assertFalse($byName['limit']['required']);

        // Backed enum surfaces its case values + default.
        self::assertSame('string', $byName['orderDir']['schema']['type']);
        self::assertSame(['asc', 'desc'], $byName['orderDir']['schema']['enum']);
        self::assertSame('desc', $byName['orderDir']['schema']['default']);

        // Nullable + defaulted → optional string in the 3.1 union form.
        self::assertSame(['string', 'null'], $byName['search']['schema']['type']);
        self::assertFalse($byName['search']['required']);
    }

    public function testTwoMapQueryStringDtosMergeAndTheLaterWinsOnAClash(): void
    {
        $byName = $this->byName($this->parameters('/merged'));

        // Both DTOs contribute their parameters…
        self::assertArrayHasKey('offset', $byName);   // ListThingsQuery only
        self::assertArrayHasKey('sort', $byName);      // SearchThingsQuery only
        self::assertArrayHasKey('limit', $byName);

        // …and on the `limit` clash the later argument wins.
        self::assertSame(50, $byName['limit']['schema']['default']);
    }

    public function testMapQueryParameterDocumentsScalarArguments(): void
    {
        $byName = $this->byName($this->parameters('/search'));

        self::assertArrayHasKey('page', $byName);
        self::assertSame('query', $byName['page']['in']);
        self::assertFalse($byName['page']['required']);
        self::assertSame('integer', $byName['page']['schema']['type']);
        self::assertSame(1, $byName['page']['schema']['default']);
    }

    public function testMapQueryParameterUsesTheAttributeName(): void
    {
        $byName = $this->byName($this->parameters('/search'));

        self::assertArrayNotHasKey('search', $byName);
        self::assertArrayHasKey('q', $byName);
        self::assertSame('query', $byName['q']['in']);
        self::assertFalse($byName['q']['required']);
        self::assertSame(['string', 'null'], $byName['q']['schema']['type']);
    }

    public function testSerializedNameOnQueryDtoPropertySetsTheWireName(): void
    {
        $byName = $this->byName($this->parameters('/search'));

        self::assertArrayHasKey('per_page', $byName);
        self::assertArrayNotHasKey('perPage', $byName);
    }

    public function testValidatorConstraintsBecomeSchemaKeywords(): void
    {
        $byName = $this->byName($this->parameters('/search'));

        // Range(min, max) → minimum/maximum.
        self::assertSame(1, $byName['per_page']['schema']['minimum']);
        self::assertSame(1000, $byName['per_page']['schema']['maximum']);

        // Length(max) → maxLength.
        self::assertSame(255, $byName['term']['schema']['maxLength']);

        // Positive + Range combine to the tightest bound.
        self::assertSame(5, $byName['score']['schema']['minimum']);
        self::assertSame(10, $byName['score']['schema']['maximum']);

        // GreaterThan → exclusiveMinimum in the 3.1 numeric form.
        self::assertSame(0, $byName['threshold']['schema']['exclusiveMinimum']);
        self::assertArrayNotHasKey('minimum', $byName['threshold']['schema']);

        // Count(max) on an array → maxItems.
        self::assertSame('array', $byName['tags']['schema']['type']);
        self::assertSame(50, $byName['tags']['schema']['maxItems']);

        // Choice → enum.
        self::assertSame(['a', 'b'], $byName['mode']['schema']['enum']);

        // …but never overrides the enum a backed enum already supplied.
        self::assertSame(['asc', 'desc'], $byName['orderDir']['schema']['enum']);
    }

    public function testDtoApiPropertyRequiredOverridesTheDefaultedRule(): void
    {
        $byName = $this->byName($this->parameters('/search'));

        // Defaulted int $limit would be optional; the attribute wins.
        self::assertTrue($byName['limit']['required']);
    }

    public function testOnlyPropertyBackedConstructorParametersAreDocumented(): void
    {
        $byName = $this->byName($this->parameters('/paged'));

        self::assertCount(2, $byName);
        self::assertArrayHasKey('page', $byName);
        self::assertArrayHasKey('per_page', $byName);
        // Constructor-only aliases are not query parameters.
        self::assertArrayNotHasKey('limit', $byName);
        self::assertArrayNotHasKey('offset', $byName);
    }

    public function testSerializedNameOnNonPromotedPropertySetsTheWireName(): void
    {
        $byName = $this->byName($this->parameters('/paged'));

        self::assertArrayHasKey('per_page', $byName);
        self::assertArrayNotHasKey('perPage', $byName);
    }

    public function testRangeOnNonPromotedPropertyBecomesSchemaKeywords(): void
    {
        $byName = $this->byName($this->parameters('/paged'));

        self::assertSame(1, $byName['per_page']['schema']['minimum']);
        self::assertSame(200, $byName['per_page']['schema']['maximum']);
    }

    public function testQueryParameterNamedLikeAPathPlaceholderIsDropped(): void
    {
        $parameters = $this->parameters('/clash/{id}');

        self::assertCount(1, $parameters);
        self::assertSame('id', $parameters[0]['name']);
        self::assertSame('path', $parameters[0]['in']);
        self::assertTrue($parameters[0]['required']);
    }

    public function testSerializedNameRenamesBodySchemaProperties(): void
    {
        $doc = $this->buildDocument();
        $properties = $doc['components']['schemas']['UpdateThingRequest']['properties'];

        // #[SerializedName] applies where #[DtoApiProperty] sets no name.
        self::assertArrayHasKey('display_name', $properties);
        self::assertArrayNotHasKey('name', $properties);

        // #[DtoApiProperty(serializedName:)] still wins over #[SerializedName].
        self::assertArrayHasKey('external_id', $properties);
        self::assertArrayNotHasKey('internal_id', $properties);
        self::assertArrayNotHasKey('id', $properties);
    }
}
