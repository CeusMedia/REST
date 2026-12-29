<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\REST\Server\Response\ResponseObserverNotifier;

/** Notifies response observers after the pipeline has prepared the response. */
final class ResponseObserverMiddleware implements MiddlewareInterface
{
	public function __construct(
		private ResponseObserverNotifier $responseObserverNotifier,
		private ResponseBodyHandler $responseBodyHandler
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		$next( $requestContext );
		if( NULL === $requestContext->route )
			return;
		$this->responseObserverNotifier->notify(
			$requestContext->request,
			$requestContext->route,
			$this->responseBodyHandler->getStatusCode( $requestContext->response )
		);
	}
}