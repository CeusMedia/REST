<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\AccessCheck\AccessCheckRunner;
use CeusMedia\Router\Log;
use RuntimeException;

/**
 * Runs access checks for a resolved route before downstream middleware.
 */
final class AccessCheckMiddleware implements MiddlewareInterface
{
	public function __construct( private AccessCheckRunner $accessCheckRunner ) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		$route	= $requestContext->route ?? throw new RuntimeException( 'Request route was not resolved' );
		$this->accessCheckRunner->check( $requestContext->request, $route );
		Log::debug( 'REST Server: handleRequest: is accessible' );
		$next( $requestContext );
	}
}