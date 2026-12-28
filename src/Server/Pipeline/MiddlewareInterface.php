<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

/**
 * A stage in the server request pipeline.
 */
interface MiddlewareInterface
{
	/**
	 * Processes a request and optionally delegates to the next pipeline stage.
	 * @param callable(RequestContext):void $next
	 */
	public function process( RequestContext $requestContext, callable $next ): void;
}