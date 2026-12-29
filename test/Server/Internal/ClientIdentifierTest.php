<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\REST\Server\Internal\ClientIdentifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ClientIdentifierTest extends TestCase
{
	/** @return array<string,array{string,int,string}> */
	public static function provideAddresses(): array
	{
		return [
			'IPv4'				=> ['198.51.100.7', 64, '198.51.100.7'],
			'IPv4 mapped'		=> ['::ffff:198.51.100.7', 64, '198.51.100.7'],
			'IPv4 by NAT64'		=> ['64:ff9b::198.51.100.7', 64, '198.51.100.7'],
			'NAT64, other prefix'	=> ['64:ff9b:1::198.51.100.7', 64, '64:ff9b:1::/64'],
			'IPv6'				=> ['2001:db8:1:2:3:4:5:6', 64, '2001:db8:1:2::/64'],
			'IPv6 upper case'	=> ['2001:DB8:1:2::9', 64, '2001:db8:1:2::/64'],
			'within a byte'		=> ['2001:db8:1:ffff::1', 52, '2001:db8:1:f000::/52'],
			'whole address'		=> ['2001:db8::1', 128, '2001:db8::1/128'],
			'no address'		=> ['', 64, 'unknown'],
		];
	}

	#[DataProvider( 'provideAddresses' )]
	public function testIdentify( string $ip, int $prefixLength, string $expected ): void
	{
		$request	= self::createStub( HttpRequest::class );
		$request->method( 'getIp' )->willReturn( $ip );
		self::assertSame( $expected, ( new ClientIdentifier( $prefixLength ) )->identify( $request ) );
	}

	public function testRejectsInvalidPrefixLength(): void
	{
		$this->expectException( InvalidArgumentException::class );
		new ClientIdentifier( 0 );
	}
}
