<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Header\Field as HeaderField;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Response\ResponseHeaderConfigurator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ResponseHeaderConfiguratorTest extends TestCase
{
	private const array ORIGINS	= ['https://a.example', 'https://b.example/'];

	/** @return array<string,array{mixed,string|null,string|null,string|null}> Setting, origin of request, allowed origin, Vary */
	public static function provideOrigins(): array
	{
		return [
			'all'					=> ['*', 'https://x.example', '*', NULL],
			'one'					=> ['https://a.example/', 'https://x.example', 'https://a.example', NULL],
			'list, first'			=> [self::ORIGINS, 'https://a.example', 'https://a.example', 'Origin'],
			'list, second'			=> [self::ORIGINS, 'https://b.example', 'https://b.example', 'Origin'],
			'list, other'			=> [self::ORIGINS, 'https://x.example', NULL, 'Origin'],
			'list, similar'			=> [self::ORIGINS, 'https://a.example.evil.example', NULL, 'Origin'],
			'list, other scheme'	=> [self::ORIGINS, 'http://a.example', NULL, 'Origin'],
			'list, "null"'			=> [self::ORIGINS, 'null', NULL, 'Origin'],
			'list, no origin'		=> [self::ORIGINS, NULL, NULL, 'Origin'],
			'none'					=> [[], 'https://a.example', NULL, NULL],
		];
	}

	#[DataProvider( 'provideOrigins' )]
	public function testAllowedOrigin( mixed $setting, ?string $origin, ?string $expected, ?string $vary ): void
	{
		$response	= $this->configure( ['allowOrigin' => $setting, 'allowMethods' => ['GET', 'PATCH'], 'allowHeaders' => 'x-token'], $origin );
		self::assertSame( $expected, $this->getHeader( $response, 'Access-Control-Allow-Origin' ) );
		self::assertSame( NULL !== $expected ? 'GET,PATCH' : NULL, $this->getHeader( $response, 'Access-Control-Allow-Methods' ) );
		self::assertSame( NULL !== $expected ? 'x-token' : NULL, $this->getHeader( $response, 'Access-Control-Allow-Headers' ) );
		self::assertSame( $vary, $this->getHeader( $response, 'Vary' ) );
	}

	public function testRejectsInvalidSetting(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->configure( ['allowOrigin' => TRUE], NULL );
	}

	/** @param array<string,mixed> $accessControl */
	private function configure( array $accessControl, ?string $origin ): HttpResponse
	{
		$request	= new HttpRequest();
		if( NULL !== $origin )
			$request->addHeader( new HeaderField( 'Origin', $origin ) );
		$response	= new HttpResponse();
		( new ResponseHeaderConfigurator() )->configure( $request, $response, [], $accessControl );
		return $response;
	}

	private function getHeader( HttpResponse $response, string $name ): ?string
	{
		if( !$response->hasHeader( $name ) )
			return NULL;
		$value	= $response->getHeader( $name, TRUE )->getValue();
		return is_string( $value ) ? $value : NULL;
	}
}
