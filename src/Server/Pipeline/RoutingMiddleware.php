<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\Router\Log;
use CeusMedia\Router\Router;

/**
 * Resolves the prepared request path before passing the route downstream.
 */
final class RoutingMiddleware implements MiddlewareInterface
{
	/**
	 *	@param	array<array-key,FormatInterface>	$formats
	*/
	public function __construct(
		private RouteResolver $routeResolver,
		private Router $router,
		private array $formats
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		ob_start();
		$formatByExtension	= NULL;
		try{
			$route	= $this->routeResolver->resolve(
				path: $requestContext->path,
				method: $requestContext->method,
				formats: $this->formats,
				router: $this->router,
				response: $requestContext->response,
				formatByExtension: $formatByExtension
			);
		}
		finally{
			$requestContext->formatByExtension	= $formatByExtension;
		}
		$requestContext->route	= $route;
		Log::debug( 'REST Server: handleRequest: resolved route', $route );
		$requestContext->buffer	= (string) ob_get_clean();

		$next( $requestContext );
	}
}