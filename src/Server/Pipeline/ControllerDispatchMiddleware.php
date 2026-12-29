<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use RuntimeException;

/**
 * Invokes the resolved route before passing its result downstream.
 */
final class ControllerDispatchMiddleware implements MiddlewareInterface
{
	public function __construct(
		private ControllerDispatcherInterface $controllerDispatcher
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		$route	= $requestContext->route ?? throw new RuntimeException( 'Request route was not resolved' );
		$requestContext->rememberCacheHeaders();
		/** @var object|array<array-key,mixed>|scalar|null $result */
		$result	= $this->controllerDispatcher->dispatch( $route );
		$requestContext->result	= $result;
		$next( $requestContext );
	}
}