<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Response\ErrorResponder;
use Throwable;

/**
 * Converts pipeline exceptions into the server's existing error response flow.
 */
final class ErrorHandlingMiddleware implements MiddlewareInterface
{
	public function __construct(
		private ErrorResponder $errorResponder,
		private bool $exposeErrors
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		try{
			$next( $requestContext );
		}
		catch( Throwable $exception ){
			while( ob_get_level() > $requestContext->outputBufferLevel )
				ob_end_clean();
			//  before headers of the exception are added
			$requestContext->restoreCacheHeaders();
			$message	= $this->errorResponder->handleException(
				$exception,
				$requestContext->response,
				$this->exposeErrors
			);
			$status	= $this->errorResponder->getStatusCode( $requestContext->response );
			$this->errorResponder->prepareConfiguredError(
				request: $requestContext->request,
				response: $requestContext->response,
				status: $status,
				message: $message,
				exception: $exception,
				formatByExtension: $requestContext->formatByExtension
			);
		}
	}
}