<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\Tests\Unit\EventSubscriber;

use LiquidRazor\DtoApiBundle\EventSubscriber\ExceptionSubscriber;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\DtoApiController;
use LiquidRazor\DtoApiBundle\Tests\Fixtures\PlainController;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;
use Symfony\Component\Serializer\Normalizer\ConstraintViolationListNormalizer;
use Symfony\Component\Serializer\Normalizer\ProblemNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Throwable;

#[CoversClass(ExceptionSubscriber::class)]
final class ExceptionSubscriberTest extends TestCase
{
    public function testNonDtoApiRequestIsIgnored(): void
    {
        $request = Request::create('/things/7');
        $request->attributes->set('_controller', PlainController::class);

        $event = $this->event(new NotFoundHttpException('gone'), $request);
        $this->subscriber()->onException($event);

        self::assertFalse($event->hasResponse());
    }

    public function testDtoApiControllerWithoutMetaIsHandled(): void
    {
        // e.g. a firewall denial thrown before kernel.controller stamped the meta
        $request = Request::create('/things/7');
        $request->attributes->set('_controller', DtoApiController::class . '::__invoke');

        $event = $this->event(new NotFoundHttpException('gone'), $request);
        $this->subscriber()->onException($event);

        self::assertTrue($event->hasResponse());
        self::assertSame(404, $event->getResponse()->getStatusCode());
        self::assertSame('application/problem+json', $event->getResponse()->headers->get('Content-Type'));
    }

    public function testNotFoundRendersProblemDetails(): void
    {
        $request = $this->dtoApiRequest();
        $event = $this->event(new NotFoundHttpException('Thing 7 not found'), $request);
        $this->subscriber()->onException($event);

        $response = $event->getResponse();
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));

        $problem = $this->problem($event);
        self::assertSame('about:blank', $problem['type']);
        self::assertSame('Not Found', $problem['title']);
        self::assertSame(404, $problem['status']);
        self::assertSame('Thing 7 not found', $problem['detail']);
        self::assertSame('/things/7', $problem['instance']);
        self::assertArrayNotHasKey('violations', $problem);
        self::assertArrayNotHasKey('message', $problem);

        self::assertSame(
            ['status' => 404, 'contentType' => 'application/problem+json', 'stream' => false, 'class' => null, 'source' => 'exception'],
            $request->attributes->get('_dtoapi.response_selected'),
        );
    }

    public function testHttpValidationExceptionRendersNativeViolations(): void
    {
        $event = $this->event(new HttpException(422, '', $this->violations()));
        $this->subscriber()->onException($event);

        $problem = $this->problem($event);
        self::assertSame(422, $problem['status']);
        self::assertSame('https://symfony.com/errors/validation', $problem['type']);
        self::assertSame('Validation Failed', $problem['title']);
        self::assertSame('name: This value should not be blank.', $problem['detail']);
        self::assertSame('/things/7', $problem['instance']);

        self::assertCount(1, $problem['violations']);
        $violation = $problem['violations'][0];
        self::assertSame('name', $violation['propertyPath']);
        self::assertSame('This value should not be blank.', $violation['title']);
        self::assertArrayHasKey('template', $violation);
        self::assertArrayHasKey('parameters', $violation);
    }

    public function testValidationExceptionDeepInChainKeepsOuterHttpStatus(): void
    {
        $exception = new HttpException(400, 'Outer problem', new RuntimeException('middle', 0, $this->violations()));
        $event = $this->event($exception);
        $this->subscriber()->onException($event);

        $problem = $this->problem($event);
        self::assertSame(400, $event->getResponse()->getStatusCode());
        self::assertSame('https://symfony.com/errors/validation', $problem['type']);
        self::assertArrayHasKey('violations', $problem);
    }

    public function testBareValidationFailedExceptionRenders422(): void
    {
        $event = $this->event($this->violations());
        $this->subscriber()->onException($event);

        $problem = $this->problem($event);
        self::assertSame(422, $event->getResponse()->getStatusCode());
        self::assertSame('https://symfony.com/errors/validation', $problem['type']);
        self::assertArrayHasKey('violations', $problem);
    }

    public function testMethodNotAllowedKeepsAllowHeader(): void
    {
        $event = $this->event(new MethodNotAllowedHttpException(['GET']));
        $this->subscriber()->onException($event);

        self::assertSame(405, $event->getResponse()->getStatusCode());
        self::assertSame('GET', $event->getResponse()->headers->get('Allow'));
    }

    public function testServerErrorLogsCriticalAndHidesMessage(): void
    {
        $handler = new TestHandler();
        $e = new RuntimeException('db exploded');

        $event = $this->event($e);
        $this->subscriber(logger: new Logger('test', [$handler]))->onException($event);

        $problem = $this->problem($event);
        self::assertSame(500, $problem['status']);
        self::assertSame('Internal Server Error', $problem['detail']);
        self::assertStringNotContainsString('db exploded', $event->getResponse()->getContent());

        $records = $handler->getRecords();
        self::assertCount(1, $records);
        self::assertSame(Level::Critical, $records[0]->level);
        self::assertSame($e, $records[0]->context['exception']);
        self::assertSame('GET', $records[0]->context['method']);
        self::assertSame('/things/7', $records[0]->context['uri']);
    }

    public function testClientErrorLogsNothing(): void
    {
        $handler = new TestHandler();

        $event = $this->event(new NotFoundHttpException('gone'));
        $this->subscriber(logger: new Logger('test', [$handler]))->onException($event);

        self::assertCount(0, $handler->getRecords());
    }

    public function testDebugOnExposesClassAndTrace(): void
    {
        $event = $this->event(new RuntimeException('boom'));
        $this->subscriber(debug: true)->onException($event);

        $problem = $this->problem($event);
        self::assertSame(RuntimeException::class, $problem['class']);
        self::assertNotEmpty($problem['trace']);
    }

    public function testDebugOffHidesClassAndTrace(): void
    {
        $event = $this->event(new RuntimeException('boom'));
        $this->subscriber()->onException($event);

        $problem = $this->problem($event);
        self::assertArrayNotHasKey('class', $problem);
        self::assertArrayNotHasKey('trace', $problem);
    }

    public function testSecurityExceptionsMapToStatuses(): void
    {
        $event = $this->event(new AccessDeniedException());
        $this->subscriber()->onException($event);
        self::assertSame(403, $event->getResponse()->getStatusCode());

        $event = $this->event(new InsufficientAuthenticationException());
        $this->subscriber()->onException($event);
        self::assertSame(401, $event->getResponse()->getStatusCode());
    }

    private function subscriber(bool $debug = false, ?LoggerInterface $logger = null): ExceptionSubscriber
    {
        return new ExceptionSubscriber(
            $logger ?? new NullLogger(),
            new Serializer([
                new ProblemNormalizer(debug: $debug),
                new ConstraintViolationListNormalizer(),
            ]),
            $debug,
        );
    }

    private function event(Throwable $e, ?Request $request = null): ExceptionEvent
    {
        return new ExceptionEvent(
            $this->kernel(),
            $request ?? $this->dtoApiRequest(),
            HttpKernelInterface::MAIN_REQUEST,
            $e,
        );
    }

    private function dtoApiRequest(): Request
    {
        $request = Request::create('/things/7');
        $request->attributes->set('_dtoapi.meta', [
            'controller' => DtoApiController::class,
            'method' => '__invoke',
        ]);

        return $request;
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

    private function violations(): ValidationFailedException
    {
        return new ValidationFailedException('payload', new ConstraintViolationList([
            new ConstraintViolation(
                'This value should not be blank.',
                'This value should not be blank.',
                [],
                'payload',
                'name',
                '',
            ),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function problem(ExceptionEvent $event): array
    {
        return json_decode($event->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
