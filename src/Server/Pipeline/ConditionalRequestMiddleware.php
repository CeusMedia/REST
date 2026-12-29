<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Request\ConditionalRequestEvaluator;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;

/**
 * Applies conditional request validators after controller dispatch.
 */
final class ConditionalRequestMiddleware implements MiddlewareInterface
{
	public function __construct(
		private ConditionalRequestEvaluator $conditionalRequestEvaluator,
		private ResponseBodyHandler $responseBodyHandler
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		if( $requestContext->isFormatByAccept && NULL !== $requestContext->format )
			$this->conditionalRequestEvaluator->addFormatToETag( $requestContext->response, $requestContext->format );
		if( $this->conditionalRequestEvaluator->isNotModified(
			$requestContext->request,
			$requestContext->response,
			$this->responseBodyHandler->getStatusCode( $requestContext->response )
		) )
			$requestContext->response->setStatus( 304 );
		$next( $requestContext );
	}
}