<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Pipeline;

use CeusMedia\Common\Net\HTTP\Header\Field as HeaderField;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\Router\Route;

/**
 * Carries request-specific state through the server pipeline.
 */
final class RequestContext
{
	public ?Route $route	= NULL;
	public ?FormatInterface $format	= NULL;
	public ?FormatInterface $formatByExtension	= NULL;

	/** Whether the format was chosen by the Accept header, so the same URL has several representations */
	public bool $isFormatByAccept	= FALSE;

	public string $buffer	= '';

	/** @var object|array<array-key,mixed>|scalar|null */
	public mixed $result	= NULL;

	/** Headers which allow to cache or revalidate a response */
	private const array CACHE_HEADERS	= ['Cache-Control', 'Expires', 'Pragma', 'ETag', 'Last-Modified'];

	/** @var list<HeaderField>|NULL Cache headers before the controller was called, NULL if it was not */
	private ?array $cacheHeaders	= NULL;

	/** @var array<string,mixed> Middleware-specific attributes for this request. */
	private array $attributes	= [];

	public static function fromHttp( HttpRequest $request, HttpResponse $response ): self
	{
		return new self(
			request: $request,
			response: $response,
			path: $request->getPath(),
			method: $request->getMethod()->get(),
			outputBufferLevel: ob_get_level()
		);
	}

	public function __construct(
		public readonly HttpRequest $request,
		public readonly HttpResponse $response,
		public string $path,
		public readonly string $method,
		public readonly int $outputBufferLevel
	) {}

	/** Remembers the cache headers of the response, to be called before the controller. */
	public function rememberCacheHeaders(): void
	{
		$this->cacheHeaders	= [];
		foreach( self::CACHE_HEADERS as $name )
			foreach( $this->response->getHeader( $name, FALSE ) as $header )
				$this->cacheHeaders[]	= clone $header;
	}

	/**
	 * Drops cache headers set by the controller, since they are meant for its result, not for an error.
	 * Those set before, e.g. by option responseHeaders, are restored. Without controller call, nothing is changed.
	 */
	public function restoreCacheHeaders(): void
	{
		if( NULL === $this->cacheHeaders )
			return;
		foreach( self::CACHE_HEADERS as $name )
			$this->response->headers->removeByName( $name );
		foreach( $this->cacheHeaders as $header )
			$this->response->addHeader( $header );
	}

	/**
	 * Stores a pipeline-specific value for this request.
	 * @param mixed $value Middleware-specific state.
	 */
	public function setAttribute( string $name, mixed $value ): void
	{
		$this->attributes[$name]	= $value;
	}

	/**
	 * Returns a pipeline-specific value for this request.
	 * @param mixed $default Value returned when the attribute is absent.
	 * @return mixed Middleware-specific state.
	 */
	public function getAttribute( string $name, mixed $default = NULL ): mixed
	{
		return array_key_exists( $name, $this->attributes ) ? $this->attributes[$name] : $default;
	}

	public function hasAttribute( string $name ): bool
	{
		return array_key_exists( $name, $this->attributes );
	}
}