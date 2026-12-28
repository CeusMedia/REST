<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Request\RouteResolver;
use CeusMedia\REST\Server\Response\OptionsResponder;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\Router\Router;

/**
 * Short-circuits requests handled by the automatic OPTIONS responder.
 */
final class OptionsMiddleware implements MiddlewareInterface
{
	public function __construct(
		private OptionsResponder $optionsResponder,
		private RouteResolver $routeResolver,
		private Router $router,
		private ResponseBodyHandler $responseBodyHandler
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		if( $this->optionsResponder->handle(
			request: $requestContext->request,
			response: $requestContext->response,
			path: $requestContext->path,
			routeResolver: $this->routeResolver,
			router: $this->router,
			responseBodyHandler: $this->responseBodyHandler
		) )
			return;
		$next( $requestContext );
	}
}