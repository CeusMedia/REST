<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Pipeline\RequestContext;
use PHPUnit\Framework\TestCase;

class RequestContextTest extends TestCase
{
	public function testFromHttpCapturesRequestStateAndOutputBufferLevel(): void
	{
		$request	= new HttpRequest();
		$request->getMethod()->set( 'POST' );
		$response	= new HttpResponse();
		$bufferLevel	= ob_get_level();

		$requestContext	= RequestContext::fromHttp( $request, $response );

		self::assertSame( $request, $requestContext->request );
		self::assertSame( $response, $requestContext->response );
		self::assertSame( '/', $requestContext->path );
		self::assertSame( 'POST', $requestContext->method );
		self::assertSame( $bufferLevel, $requestContext->outputBufferLevel );
	}
}