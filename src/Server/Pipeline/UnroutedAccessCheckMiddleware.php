<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\AccessCheck\AccessCheckRunner;
use Throwable;

/**
 * Runs access checks supporting requests without route, if no route was resolved downstream:
 * unknown paths, methods not allowed and automatic OPTIONS responses do not reach AccessCheckMiddleware.
 */
final class UnroutedAccessCheckMiddleware implements MiddlewareInterface
{
	public function __construct( private AccessCheckRunner $accessCheckRunner ) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		try{
			$next( $requestContext );
		}
		catch( Throwable $exception ){
			$this->check( $requestContext );
			throw $exception;
		}
		$this->check( $requestContext );
	}

	/** Throws if denied, which replaces the prepared response or error. */
	private function check( RequestContext $requestContext ): void
	{
		if( NULL === $requestContext->route )
			$this->accessCheckRunner->checkUnrouted( $requestContext->request );
	}
}
