<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Request\ContentNegotiator;

/**
 * Selects the response format before the request reaches the controller.
 */
final class ContentNegotiationMiddleware implements MiddlewareInterface
{
	/**
	 *	@param	array<array-key,FormatInterface>	$formats
	 */
	public function __construct(
		private ContentNegotiator $contentNegotiator,
		private array $formats,
		private ?string $forceMimeType,
		private ?string $defaultMimeType
	) {}

	public function process( RequestContext $requestContext, callable $next ): void
	{
		$requestContext->format	= $this->contentNegotiator->negotiate(
			formatByExtension: $requestContext->formatByExtension,
			forceMimeType: $this->forceMimeType,
			acceptHeader: $this->contentNegotiator->getAcceptHeaderValue( $requestContext->request ),
			formats: $this->formats,
			defaultMimeType: $this->defaultMimeType
		);
		$requestContext->isFormatByAccept	= $this->contentNegotiator->dependsOnAcceptHeader(
			$requestContext->formatByExtension,
			$this->forceMimeType
		);
		$next( $requestContext );
		//  after the controller, which may have set an own Vary header; errors are handled by ErrorResponder
		$this->contentNegotiator->addVaryHeader(
			$requestContext->response,
			$requestContext->formatByExtension,
			$this->forceMimeType
		);
	}
}