<?php
declare(strict_types=1);

use CeusMedia\REST\Server\Request\JsonRequestBody;
use PHPUnit\Framework\TestCase;

class JsonRequestBodyTest extends TestCase
{
	public function testDecodesJsonObjectWithMediaTypeParameters(): void
	{
		self::assertSame(
			['name' => 'Alice'],
			JsonRequestBody::decode( '{"name":"Alice"}', 'Application/JSON; charset=utf-8' )
		);
	}

	public function testAcceptsStructuredJsonMediaTypes(): void
	{
		self::assertSame(
			['detail' => 'Not found'],
			JsonRequestBody::decode( '{"detail":"Not found"}', 'application/problem+json' )
		);
	}

	public function testDecodesJsonArrays(): void
	{
		self::assertSame( ['one', 'two'], JsonRequestBody::decode( '["one","two"]', 'application/json' ) );
	}

	public function testAllowsMissingOptionalBody(): void
	{
		self::assertSame( [], JsonRequestBody::decode( '', NULL, FALSE ) );
	}

	public function testRejectsMissingRequiredBody(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionCode( 400 );
		JsonRequestBody::decode( '', 'application/json' );
	}

	public function testRejectsMalformedJsonAsBadRequest(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionCode( 400 );
		JsonRequestBody::decode( '{"name":', 'application/json' );
	}

	public function testRejectsNonJsonContentTypeAsUnsupportedMediaType(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionCode( 415 );
		JsonRequestBody::decode( '{"name":"Alice"}', 'text/plain' );
	}

	public function testRejectsScalarJsonRoot(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionCode( 400 );
		JsonRequestBody::decode( '"Alice"', 'application/json' );
	}
}