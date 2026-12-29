<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;

/**
 * Runs request middleware in the configured order.
 */
final class ServerKernel
{
	/** @var list<MiddlewareInterface> */
	private array $registeredMiddleware	= [];

	/**
	 * @param list<MiddlewareInterface> $middleware
	 * @param list<MiddlewareInterface> $outerMiddleware
	 */
	public function __construct(
		private array $middleware = [],
		private array $outerMiddleware = []
	) {}

	/** Adds middleware around the configured pipeline, preserving registration order. */
	public function addMiddleware( MiddlewareInterface $middleware ): void
	{
		$this->registeredMiddleware[]	= $middleware;
	}

	public function handle( RequestContext $requestContext ): HttpResponse
	{
		$next	= static function( RequestContext $context ): void {};
		$middlewareList	= [ ...$this->outerMiddleware, ...$this->registeredMiddleware, ...$this->middleware ];
		foreach( array_reverse( $middlewareList ) as $middleware ){
			$downstream	= $next;
			$next		= static function( RequestContext $context ) use ( $middleware, $downstream ): void {
				$middleware->process( $context, $downstream );
			};
		}
		$next( $requestContext );
		return $requestContext->response;
	}
}