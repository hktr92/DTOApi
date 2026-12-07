<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Unit\EventSubscriber;

use LiquidRazor\DtoApiBundle\EventSubscriber\RequestDtoSubscriber;
use LiquidRazor\DtoApiBundle\Lib\Response\ResponseMappingResolver;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\CreateThingController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;

#[CoversClass(RequestDtoSubscriber::class)]
final class RequestDtoSubscriberTest extends TestCase
{
    public function testInvalidRequestDtoThrowsUnprocessableEntityWrappingViolations(): void
    {
        try {
            $this->subscriber()->onController($this->controllerEvent('{}'));
            self::fail('Expected UnprocessableEntityHttpException');
        } catch (UnprocessableEntityHttpException $e) {
            $previous = $e->getPrevious();
            self::assertInstanceOf(ValidationFailedException::class, $previous);
            self::assertCount(1, $previous->getViolations());
            self::assertSame('name', $previous->getViolations()[0]->getPropertyPath());
        }
    }

    public function testMalformedBodyThrowsBadRequestWithoutSerializerInternals(): void
    {
        try {
            $this->subscriber()->onController($this->controllerEvent('{'));
            self::fail('Expected BadRequestHttpException');
        } catch (BadRequestHttpException $e) {
            self::assertSame('Malformed request body.', $e->getMessage());
            self::assertNotNull($e->getPrevious());
            self::assertStringNotContainsString($e->getMessage(), $e->getPrevious()->getMessage());
        }
    }

    private function subscriber(): RequestDtoSubscriber
    {
        return new RequestDtoSubscriber(
            new Serializer([new ObjectNormalizer()], [new JsonEncoder()]),
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            new ResponseMappingResolver(),
        );
    }

    private function controllerEvent(string $body): ControllerEvent
    {
        $request = Request::create('/things', 'POST', [], [], [], [], $body);
        $request->headers->set('Content-Type', 'application/json');

        return new ControllerEvent(
            $this->kernel(),
            [new CreateThingController(), 'create'],
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
    }

    private function kernel(): HttpKernelInterface
    {
        return new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };
    }
}
