<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\Common\Net\HTTP\Method as HttpMethod;

/**
 * Rejects requests with unknown HTTP methods, e.g. PROPFIND, before routing.
 */
final class MethodSupportMiddleware implements MiddlewareInterface
{
	public function process( RequestContext $requestContext, callable $next ): void
	{
		if( !in_array( $requestContext->method, HttpMethod::$methods, TRUE ) )
			throw new MethodNotImplementedException( 'Not Implemented', 501 );
		$next( $requestContext );
	}
}
