<?php

declare(strict_types=1);

namespace LiquidRazor\DtoApiBundle\EventSubscriber;

use LiquidRazor\DtoApiBundle\Lib\Attributes\DtoApi;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Throwable;

final readonly class ExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private LoggerInterface     $logger,
        private NormalizerInterface $normalizer,
        private bool                $debug = false,
    ) {}

    public static function getSubscribedEvents(): array
    {
        // Run fairly early so other listeners can still override if needed
        return [ KernelEvents::EXCEPTION => ['onException', 50] ];
    }

    public function onException(ExceptionEvent $event): void
    {
        $req = $event->getRequest();
        if (!$this->isDtoApiRequest($req)) {
            return;
        }

        $e          = $event->getThrowable();
        $renderable = $this->withValidationPrevious($e);
        $status     = $this->resolveStatusCode($renderable);

        if ($status >= 500) {
            $this->logger->critical('Uncaught exception on DtoApi route', [
                'exception' => $e,
                'method'    => $req->getMethod(),
                'uri'       => $req->getRequestUri(),
            ]);
        }

        $req->attributes->set('_dtoapi.response_selected', [
            'status'      => $status,
            'contentType' => 'application/problem+json',
            'stream'      => false,
            'class'       => null,
            'source'      => 'exception',
        ]);

        $flat = FlattenException::createFromThrowable($renderable, $status);

        /** @var array<string,mixed> $data */
        $data = $this->normalizer->normalize($flat, 'json', [
            'exception' => $renderable,
            'debug'     => $this->debug,
        ]);

        // When violations were rendered the shape is already Symfony's native
        // validation problem (context keys would leak into it, so nothing is
        // passed through). Otherwise fill the RFC 9457 fields ProblemNormalizer
        // leaves generic: type/title default to an RFC 2616 link and
        // "An error occurred", detail to the status text outside debug.
        if (!isset($data['violations'])) {
            $data['type'] = 'about:blank';
            $data['title'] = $flat->getStatusText();
            $data['detail'] = $e->getMessage() !== '' && ($status < 500 || $this->debug)
                ? $e->getMessage()
                : $flat->getStatusText();
        }
        $data['instance'] = $req->getRequestUri();

        $headers = $flat->getHeaders();
        $headers['Content-Type'] = 'application/problem+json';
        $event->setResponse(new JsonResponse($data, $status, $headers));
    }

    /**
     * Requests handled here are DtoApi routes: either hydration already ran and
     * stamped `_dtoapi.meta`, or the resolved controller carries `#[DtoApi]`
     * (covers exceptions thrown before kernel.controller, e.g. firewall denials).
     */
    private function isDtoApiRequest(Request $req): bool
    {
        if ($req->attributes->has('_dtoapi.meta')) {
            return true;
        }

        $controller = $req->attributes->get('_controller');
        $class = match (true) {
            is_string($controller) && str_contains($controller, '::') => explode('::', $controller, 2)[0],
            is_string($controller) => $controller,
            is_array($controller) => is_object($controller[0] ?? null) ? $controller[0]::class : ($controller[0] ?? null),
            is_object($controller) => $controller::class,
            default => null,
        };

        if (!is_string($class) || !class_exists($class)) {
            return false;
        }

        return (new ReflectionClass($class))->getAttributes(DtoApi::class) !== [];
    }

    /**
     * ProblemNormalizer renders `violations` only when the reported throwable is
     * an HttpExceptionInterface whose direct previous is the ValidationFailedException.
     * Re-wrap chains that hide it deeper: an outer HttpException keeps its status,
     * message and headers; anything else becomes a 422.
     */
    private function withValidationPrevious(Throwable $e): Throwable
    {
        $validation = null;
        for ($t = $e; $t !== null; $t = $t->getPrevious()) {
            if ($t instanceof ValidationFailedException) {
                $validation = $t;
                break;
            }
        }

        if ($validation === null) {
            return $e;
        }

        if (!$e instanceof HttpExceptionInterface) {
            return new UnprocessableEntityHttpException('', $validation);
        }

        if ($e->getPrevious() === $validation) {
            return $e;
        }

        return new HttpException($e->getStatusCode(), $e->getMessage(), $validation, $e->getHeaders(), $e->getCode());
    }

    /**
     * Maps well-known exception types to their correct HTTP status codes.
     *
     * Symfony's security exceptions ({@see \Symfony\Component\Security\Core\Exception\AccessDeniedException},
     * {@see \Symfony\Component\Security\Core\Exception\AuthenticationException}) do not implement
     * {@see HttpExceptionInterface}, so a plain `instanceof` check would misclassify them as 500.
     *
     * The FQCN strings are used intentionally so that this bundle works without
     * a hard dependency on {@code symfony/security-core}.
     */
    private function resolveStatusCode(Throwable $e): int
    {
        if ($e instanceof HttpExceptionInterface) {
            return $e->getStatusCode();
        }

        // is_a() with string FQCNs so this bundle works without symfony/security-core.
        if (is_a($e, 'Symfony\Component\Security\Core\Exception\AccessDeniedException')) {
            return Response::HTTP_FORBIDDEN;
        }

        if (is_a($e, 'Symfony\Component\Security\Core\Exception\AuthenticationException')) {
            return Response::HTTP_UNAUTHORIZED;
        }

        return 500;
    }
}
