<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\OpenApi\Schema;

use BackedEnum;
use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApiProperty;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionEnum;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\LessThan;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Component\Validator\Constraints\Range;
use Throwable;

use function array_values;
use function class_exists;
use function enum_exists;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function max;
use function min;

/**
 * Reflects the query-string inputs of a controller method — every
 * #[MapQueryString] DTO and every #[MapQueryParameter] scalar — into OpenAPI
 * `{name, in: query, required, schema}` parameter entries.
 *
 * Self-contained on purpose: it borrows nothing from OpenApiBuilder internals
 * so the planned unification of the schema engines can lift it as-is.
 */
final class QueryParameterFactory
{
    /**
     * One entry per query input of the method, in argument declaration order.
     * Several #[MapQueryString] arguments merge; on a wire-name clash the
     * later argument wins.
     *
     * @return list<array<string, mixed>>
     * @throws ReflectionException
     */
    public function forMethod(ReflectionMethod $method): array
    {
        $byName = [];
        foreach ($method->getParameters() as $argument) {
            if ($argument->getAttributes(MapQueryString::class) !== []) {
                foreach ($this->forDtoArgument($argument) as $parameter) {
                    $byName[$parameter['name']] = $parameter;
                }
                continue;
            }

            $attribute = $argument->getAttributes(MapQueryParameter::class)[0] ?? null;
            if ($attribute === null) {
                continue;
            }

            $name = $attribute->newInstance()->name ?? $argument->getName();
            $parameter = $this->forParameter($argument, $name);
            if ($parameter !== null) {
                $byName[$name] = $parameter;
            }
        }

        return array_values($byName);
    }

    /**
     * One entry per constructor parameter of the DTO bound via
     * #[MapQueryString]. Returns [] for a non-class or constructor-less DTO.
     *
     * @return list<array<string, mixed>>
     * @throws ReflectionException
     */
    private function forDtoArgument(ReflectionParameter $argument): array
    {
        $type = $argument->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return [];
        }

        $dto = $type->getName();
        if (!class_exists($dto)) {
            return [];
        }

        $class = new ReflectionClass($dto);
        $constructor = $class->getConstructor();
        if ($constructor === null) {
            return [];
        }

        $parameters = [];
        foreach ($constructor->getParameters() as $parameter) {
            // Only property-backed parameters are documented: a constructor
            // argument with no same-named property is a constructor-only
            // input (deprecated alias, derived value), not a query parameter.
            if (!$class->hasProperty($parameter->getName())) {
                continue;
            }
            $entry = $this->forParameter($parameter);
            if ($entry !== null) {
                $parameters[] = $entry;
            }
        }

        return $parameters;
    }

    /**
     * @return array<string, mixed>|null
     * @throws ReflectionException
     */
    private function forParameter(ReflectionParameter $parameter, ?string $name = null): ?array
    {
        $type = $parameter->getType();
        if (!$type instanceof ReflectionNamedType) {
            return null;
        }

        $property = $this->backingProperty($parameter);
        $meta = $this->dtoApiProperty($parameter, $property);

        $out = [
            'name' => $name ?? $this->wireName($parameter, $property, $meta),
            'in' => 'query',
            'required' => $meta?->required
                ?? (!$type->allowsNull() && !$parameter->isDefaultValueAvailable()),
            'schema' => $this->schema($parameter, $type, $property, $meta),
        ];

        if ($meta?->description !== null) {
            $out['description'] = $meta->description;
        }
        if ($meta?->example !== null) {
            $out['example'] = $meta->example;
        }

        return $out;
    }

    /**
     * The ReflectionProperty backing a constructor parameter — promoted or
     * declared on the class and assigned in the constructor — so
     * property-targeted attributes (#[SerializedName], #[DtoApiProperty],
     * Symfony constraints) stay reachable. null for everything else, which
     * includes #[MapQueryParameter] scalars: their declaring function is a
     * controller method, not a constructor, so they have no backing property.
     */
    private function backingProperty(ReflectionParameter $parameter): ?ReflectionProperty
    {
        $function = $parameter->getDeclaringFunction();
        if (!$function instanceof ReflectionMethod || !$function->isConstructor()) {
            return null;
        }

        $class = $parameter->getDeclaringClass();
        return $class !== null && $class->hasProperty($parameter->getName())
            ? $class->getProperty($parameter->getName())
            : null;
    }

    /**
     * Wire name precedence: #[SerializedName] on the backing property or the
     * constructor parameter, then #[DtoApiProperty(serializedName:)], then
     * #[DtoApiProperty(name:)], then the PHP name.
     */
    private function wireName(ReflectionParameter $parameter, ?ReflectionProperty $property, ?DtoApiProperty $meta): string
    {
        foreach ([$property, $parameter] as $source) {
            $name = $this->serializedName($source);
            if ($name !== null) {
                return $name;
            }
        }

        return $meta?->serializedName ?? $meta?->name ?? $parameter->getName();
    }

    private function serializedName(ReflectionProperty|ReflectionParameter|null $source): ?string
    {
        if ($source === null) {
            return null;
        }

        $attribute = $source->getAttributes(SerializedName::class)[0] ?? null;
        if ($attribute === null) {
            return null;
        }

        try {
            return $attribute->newInstance()->serializedName;
        } catch (Throwable) {
            // SerializedName cannot target a parameter; the promoted-property
            // lookup above is where it resolves.
            return null;
        }
    }

    private function dtoApiProperty(ReflectionParameter $parameter, ?ReflectionProperty $property): ?DtoApiProperty
    {
        foreach ([$property, $parameter] as $source) {
            if ($source === null) {
                continue;
            }
            $attribute = $source->getAttributes(DtoApiProperty::class)[0] ?? null;
            if ($attribute === null) {
                continue;
            }
            try {
                return $attribute->newInstance();
            } catch (Throwable) {
                // DtoApiProperty cannot target a bare parameter; skip it.
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     * @throws ReflectionException
     */
    private function schema(ReflectionParameter $parameter, ReflectionNamedType $type, ?ReflectionProperty $property, ?DtoApiProperty $meta): array
    {
        $name = $type->getName();
        $isEnum = enum_exists($name);

        $schema = match (true) {
            $name === 'int' => ['type' => 'integer'],
            $name === 'float' => ['type' => 'number'],
            $name === 'bool' => ['type' => 'boolean'],
            $name === 'array' => ['type' => 'array', 'items' => ['type' => $meta?->itemsType ?? 'string']],
            $isEnum => $this->enumSchema($name),
            default => ['type' => 'string'],
        };

        // OpenAPI 3.1 nullable union — never `nullable: true`.
        if ($type->allowsNull() && is_string($schema['type'] ?? null)) {
            $schema['type'] = [$schema['type'], 'null'];
        }

        if ($parameter->isDefaultValueAvailable()) {
            $default = $parameter->getDefaultValue();
            if ($default instanceof BackedEnum) {
                $schema['default'] = $default->value;
            } elseif ($default !== null && !is_array($default)) {
                $schema['default'] = $default;
            }
        }

        return $this->applyConstraints($schema, $parameter, $property, $isEnum);
    }

    /**
     * Maps Symfony validator attributes on the property and the constructor
     * parameter to JSON Schema keywords, keeping the tightest bound when
     * several apply.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function applyConstraints(array $schema, ReflectionParameter $parameter, ?ReflectionProperty $property, bool $isEnum): array
    {
        $minimum = $maximum = $exclusiveMinimum = $exclusiveMaximum = null;
        $minLength = $maxLength = $minItems = $maxItems = null;
        $enum = null;

        foreach ($this->constraints($parameter, $property) as $constraint) {
            // Positive* must precede the GreaterThan*/LessThan* parents they extend.
            if ($constraint instanceof Positive) {
                $minimum = self::highest($minimum, 1);
            } elseif ($constraint instanceof PositiveOrZero) {
                $minimum = self::highest($minimum, 0);
            } elseif ($constraint instanceof GreaterThan) {
                if (is_int($constraint->value) || is_float($constraint->value)) {
                    $exclusiveMinimum = self::highest($exclusiveMinimum, $constraint->value);
                }
            } elseif ($constraint instanceof LessThan) {
                if (is_int($constraint->value) || is_float($constraint->value)) {
                    $exclusiveMaximum = self::lowest($exclusiveMaximum, $constraint->value);
                }
            } elseif ($constraint instanceof GreaterThanOrEqual) {
                if (is_int($constraint->value) || is_float($constraint->value)) {
                    $minimum = self::highest($minimum, $constraint->value);
                }
            } elseif ($constraint instanceof LessThanOrEqual) {
                if (is_int($constraint->value) || is_float($constraint->value)) {
                    $maximum = self::lowest($maximum, $constraint->value);
                }
            } elseif ($constraint instanceof Range) {
                if (is_int($constraint->min) || is_float($constraint->min)) {
                    $minimum = self::highest($minimum, $constraint->min);
                }
                if (is_int($constraint->max) || is_float($constraint->max)) {
                    $maximum = self::lowest($maximum, $constraint->max);
                }
            } elseif ($constraint instanceof Length) {
                if (is_int($constraint->min)) {
                    $minLength = self::highest($minLength, $constraint->min);
                }
                if (is_int($constraint->max)) {
                    $maxLength = self::lowest($maxLength, $constraint->max);
                }
            } elseif ($constraint instanceof Count) {
                if (is_int($constraint->min)) {
                    $minItems = self::highest($minItems, $constraint->min);
                }
                if (is_int($constraint->max)) {
                    $maxItems = self::lowest($maxItems, $constraint->max);
                }
            } elseif ($constraint instanceof Choice) {
                // A backed enum already carries its cases as the enum.
                if (!$isEnum && $enum === null && is_array($constraint->choices)) {
                    $enum = array_values($constraint->choices);
                }
            }
        }

        // The tighter of an inclusive and an exclusive bound wins: the higher
        // value, and on a tie the exclusive one (x > n excludes more than x >= n).
        if ($minimum !== null && ($exclusiveMinimum === null || $minimum > $exclusiveMinimum)) {
            $schema['minimum'] = $minimum;
        } elseif ($exclusiveMinimum !== null) {
            $schema['exclusiveMinimum'] = $exclusiveMinimum;
        }
        if ($maximum !== null && ($exclusiveMaximum === null || $maximum < $exclusiveMaximum)) {
            $schema['maximum'] = $maximum;
        } elseif ($exclusiveMaximum !== null) {
            $schema['exclusiveMaximum'] = $exclusiveMaximum;
        }
        if ($minLength !== null) { $schema['minLength'] = $minLength; }
        if ($maxLength !== null) { $schema['maxLength'] = $maxLength; }
        if ($minItems !== null) { $schema['minItems'] = $minItems; }
        if ($maxItems !== null) { $schema['maxItems'] = $maxItems; }
        if ($enum !== null) { $schema['enum'] = $enum; }

        return $schema;
    }

    /**
     * Instantiable Symfony constraints found on the property and the
     * constructor parameter. Attributes that fail to instantiate — a class
     * that does not exist, or one that cannot target the parameter — are
     * skipped.
     *
     * @return list<Constraint>
     */
    private function constraints(ReflectionParameter $parameter, ?ReflectionProperty $property): array
    {
        $constraints = [];
        foreach ([$property, $parameter] as $source) {
            if ($source === null) {
                continue;
            }
            foreach ($source->getAttributes(Constraint::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                try {
                    $constraints[] = $attribute->newInstance();
                } catch (Throwable) {
                    continue;
                }
            }
        }

        return $constraints;
    }

    private static function highest(int|float|null $current, int|float $candidate): int|float
    {
        return $current === null ? $candidate : max($current, $candidate);
    }

    private static function lowest(int|float|null $current, int|float $candidate): int|float
    {
        return $current === null ? $candidate : min($current, $candidate);
    }

    /**
     * @param class-string $enum
     *
     * @return array<string, mixed>
     * @throws ReflectionException
     */
    private function enumSchema(string $enum): array
    {
        $reflection = new ReflectionEnum($enum);
        $backingType = $reflection->getBackingType();
        $type = ($backingType instanceof ReflectionNamedType && $backingType->getName() === 'int')
            ? 'integer'
            : 'string';

        $values = [];
        foreach ($reflection->getCases() as $case) {
            $instance = $case->getValue();
            if ($instance instanceof BackedEnum) {
                $values[] = $instance->value;
            }
        }

        return ['type' => $type, 'enum' => $values];
    }
}
