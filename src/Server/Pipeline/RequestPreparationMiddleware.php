<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\Router\Log;
use CeusMedia\Router\Router;

/**
 * Normalizes the request path and configures the router method before routing.
 */
final class RequestPreparationMiddleware implements MiddlewareInterface
{
	public function __construct(
		private RouteResolver $routeResolver,
		private Router $router
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		Log::debug( 'REST Server: handleRequest: path => '.$requestContext->path );
		$requestContext->path	= $this->routeResolver->normalizePath( $requestContext->path );
		$this->router->setMethod( $requestContext->method );
		$next( $requestContext );
	}
}