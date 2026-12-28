<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use CeusMedia\REST\Server\Response\SuccessResponder;
use RuntimeException;

/**
 * Prepares the successful response after controller dispatch.
 */
final class SuccessResponseMiddleware implements MiddlewareInterface
{
	public function __construct(
		private SuccessResponder $successResponder,
		private ResponseBodyHandler $responseBodyHandler
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		$format	= $requestContext->format ?? throw new RuntimeException( 'Response format was not negotiated' );
		/** @var object|array<array-key,mixed>|scalar|null $result */
		$result	= $requestContext->result;
		$next( $requestContext );
		$this->successResponder->prepareResponse(
			request: $requestContext->request,
			response: $requestContext->response,
			result: $result,
			format: $format,
			buffer: $requestContext->buffer,
			responseBodyHandler: $this->responseBodyHandler
		);
	}
}