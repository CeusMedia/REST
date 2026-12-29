<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Header\Field as HeaderField;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\JSON as JsonFormat;
use CeusMedia\REST\Server\Pipeline\ContentNegotiationMiddleware;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use CeusMedia\REST\Server\Request\ContentNegotiator;
use PHPUnit\Framework\TestCase;

class ContentNegotiationMiddlewareTest extends TestCase
{
	public function testAcceptHeaderFieldsAreCombined(): void
	{
		$request	= new HttpRequest();
		$request->addHeader( new HeaderField( 'Accept', 'text/html' ) );
		$request->addHeader( new HeaderField( 'Accept', 'application/json' ) );

		self::assertSame( 'text/html, application/json', (new ContentNegotiator())->getAcceptHeaderValue( $request ) );
	}

	public function testNegotiatedFormatIsStoredBeforePassingRequestDownstream(): void
	{
		$format	= new JsonFormat();
		$middleware	= new ContentNegotiationMiddleware( new ContentNegotiator(), [$format], NULL, 'application/json' );
		$requestContext	= $this->createRequestContext();

		$middleware->process( $requestContext, static function( RequestContext $context ) use ( $format ): void {
			self::assertSame( $format, $context->format );
		} );
	}

	public function testNegotiationFailureDoesNotPassRequestDownstream(): void
	{
		$middleware	= new ContentNegotiationMiddleware( new ContentNegotiator(), [], NULL, NULL );
		$nextCalled	= FALSE;

		try{
			$middleware->process( $this->createRequestContext(), static function( RequestContext $context ) use ( &$nextCalled ): void {
				$nextCalled	= TRUE;
			} );
			self::fail( 'Expected content negotiation failure to propagate' );
		}
		catch( RuntimeException $e ){
			self::assertSame( 406, $e->getCode() );
		}

		self::assertFalse( $nextCalled );
	}

	public function testVaryHeaderIsAddedIfFormatDependsOnAcceptHeader(): void
	{
		self::assertSame( ['Accept'], $this->getVaryValues() );
	}

	public function testVaryHeaderIsOmittedIfFormatIsForcedOrSelectedByExtension(): void
	{
		self::assertSame( [], $this->getVaryValues( forceMimeType: 'application/json' ) );
		self::assertSame( [], $this->getVaryValues( formatByExtension: new JsonFormat() ) );
	}

	public function testVaryHeaderOfControllerIsKept(): void
	{
		self::assertSame( ['Origin', 'Accept'], $this->getVaryValues( controllerValue: 'Origin' ) );
		self::assertSame( ['Origin, accept'], $this->getVaryValues( controllerValue: 'Origin, accept' ) );
		self::assertSame( ['*'], $this->getVaryValues( controllerValue: '*' ) );
	}

	/** @return list<mixed> Values of all Vary headers after a request, whose controller sets the given value */
	private function getVaryValues( ?string $forceMimeType = NULL, ?JsonFormat $formatByExtension = NULL, ?string $controllerValue = NULL ): array
	{
		$requestContext	= $this->createRequestContext();
		$requestContext->formatByExtension	= $formatByExtension;
		$middleware	= new ContentNegotiationMiddleware( new ContentNegotiator(), [new JsonFormat()], $forceMimeType, NULL );
		$middleware->process( $requestContext, static function( RequestContext $context ) use ( $controllerValue ): void {
			if( NULL !== $controllerValue )
				$context->response->setHeader( 'Vary', $controllerValue );
		} );
		$values	= [];
		foreach( $requestContext->response->getHeaders() as $header )
			if( $header instanceof HeaderField && 'vary' === strtolower( $header->getName() ) )
				$values[]	= $header->getValue();
		return $values;
	}

	private function createRequestContext(): RequestContext
	{
		return new RequestContext(
			request: new HttpRequest(),
			response: new HttpResponse(),
			path: '/users',
			method: 'GET',
			outputBufferLevel: ob_get_level()
		);
	}
}