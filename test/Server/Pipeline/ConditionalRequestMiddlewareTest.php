<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\REST\Server\Format\HTML as HtmlFormat;
use CeusMedia\REST\Server\Format\JSON as JsonFormat;
use CeusMedia\REST\Server\Pipeline\ConditionalRequestMiddleware;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Request\ConditionalRequestEvaluator;
use CeusMedia\REST\Server\Response\ResponseBodyHandler;
use PHPUnit\Framework\TestCase;

class ConditionalRequestMiddlewareTest extends TestCase
{
	public function testMatchingValidatorSetsNotModifiedStatusBeforePassingDownstream(): void
	{
		$request	= new HttpRequest();
		$request->addHeaderPair( 'If-None-Match', 'W/"v1"' );
		$response	= new HttpResponse();
		$response->addHeaderPair( 'ETag', '"v1"' );
		$middleware	= new ConditionalRequestMiddleware( new ConditionalRequestEvaluator(), new ResponseBodyHandler() );
		$requestContext	= $this->createRequestContext( $request, $response );

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( $requestContext ): void {
			self::assertSame( $requestContext, $context );
			self::assertSame( '304 Not Modified', $context->response->getStatus() );
		} );
	}

	public function testUnmatchedValidatorDoesNotChangeResponseStatus(): void
	{
		$request	= new HttpRequest();
		$request->addHeaderPair( 'If-None-Match', '"other"' );
		$response	= new HttpResponse();
		$response->addHeaderPair( 'ETag', '"v1"' );
		$nextCalled	= FALSE;
		$middleware	= new ConditionalRequestMiddleware( new ConditionalRequestEvaluator(), new ResponseBodyHandler() );

		$middleware->process( $this->createRequestContext( $request, $response ), static function() use ( &$nextCalled, $response ): void {
			$nextCalled	= TRUE;
			self::assertSame( '200 OK', $response->getStatus() );
		} );

		self::assertTrue( $nextCalled );
	}

	public function testNegotiatedFormatIsAppendedToETag(): void
	{
		self::assertSame( ['"v1-json"', 200], $this->processETag( '"v1"', new JsonFormat() ) );
		self::assertSame( ['"v1-html"', 200], $this->processETag( '"v1"', new HtmlFormat() ) );
		self::assertSame( ['W/"v1-json"', 200], $this->processETag( 'W/"v1"', new JsonFormat() ) );
		self::assertSame( ['malformed', 200], $this->processETag( 'malformed', new JsonFormat() ) );
	}

	public function testETagOfOtherFormatDoesNotMatch(): void
	{
		self::assertSame( ['"v1-json"', 304], $this->processETag( '"v1"', new JsonFormat(), '"v1-json"' ) );
		self::assertSame( ['"v1-html"', 200], $this->processETag( '"v1"', new HtmlFormat(), '"v1-json"' ) );
	}

	public function testETagIsKeptIfFormatDoesNotDependOnAcceptHeader(): void
	{
		self::assertSame( ['"v1"', 304], $this->processETag( '"v1"', new JsonFormat(), '"v1"', FALSE ) );
	}

	/** @return array{mixed,int} ETag and status of the response */
	private function processETag( string $etag, FormatInterface $format, ?string $ifNoneMatch = NULL, bool $isFormatByAccept = TRUE ): array
	{
		$request	= new HttpRequest();
		if( NULL !== $ifNoneMatch )
			$request->addHeaderPair( 'If-None-Match', $ifNoneMatch );
		$response	= new HttpResponse();
		$response->addHeaderPair( 'ETag', $etag );
		$requestContext	= $this->createRequestContext( $request, $response );
		$requestContext->format	= $format;
		$requestContext->isFormatByAccept	= $isFormatByAccept;
		$bodyHandler	= new ResponseBodyHandler();
		( new ConditionalRequestMiddleware( new ConditionalRequestEvaluator(), $bodyHandler ) )->process( $requestContext, static function(): void {} );
		return [$response->getHeader( 'ETag', TRUE )->getValue(), $bodyHandler->getStatusCode( $response )];
	}

	private function createRequestContext( HttpRequest $request, HttpResponse $response ): RequestContext
	{
		return new RequestContext(
			request: $request,
			response: $response,
			path: '/users',
			method: 'GET',
			outputBufferLevel: ob_get_level()
		);
	}
}