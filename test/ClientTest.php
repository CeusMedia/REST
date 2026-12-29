<?php
declare(strict_types=1);

use CeusMedia\REST\Client;
use CeusMedia\REST\Client\RequestException;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
	/** @var resource|NULL */
	private static $server	= NULL;

	private static string $baseUri	= '';

	public static function setUpBeforeClass(): void
	{
		//  let the system choose a free port
		$socket	= stream_socket_server( 'tcp://127.0.0.1:0' );
		self::assertIsResource( $socket );
		$address	= (string) stream_socket_get_name( $socket, FALSE );
		fclose( $socket );

		$server	= proc_open(
			[PHP_BINARY, '-S', $address, __DIR__.'/Server/Fixture/echo_request.php'],
			[1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes
		);
		self::assertIsResource( $server );
		self::$server	= $server;
		self::$baseUri	= 'http://'.$address;

		for( $attempt = 0; $attempt < 100; $attempt++ ){
			$connection	= @stream_socket_client( 'tcp://'.$address, $errorCode, $errorMessage, 1 );
			if( FALSE !== $connection ){
				fclose( $connection );
				return;
			}
			usleep( 20000 );
		}
		self::fail( 'Test server did not start' );
	}

	public static function tearDownAfterClass(): void
	{
		if( NULL === self::$server )
			return;
		proc_terminate( self::$server );
		proc_close( self::$server );
		self::$server	= NULL;
	}

	public function testBodyIsNotSentAgainWithFollowingRequests(): void
	{
		$client	= new Client( self::$baseUri );

		$post	= $this->decode( $client->post( '/login', ['password' => 'secret'] ) );
		self::assertSame( ['POST', 'password=secret'], [$post['method'], $post['body']] );

		foreach( ['GET' => $client->get( '/public' ), 'DELETE' => $client->delete( '/public' )] as $method => $response ){
			$request	= $this->decode( $response );
			self::assertSame( [$method, ''], [$request['method'], $request['body']] );
			self::assertArrayNotHasKey( 'content-type', $request['headers'] );
		}

		$put	= $this->decode( $client->put( '/users/1', ['name' => 'Carol'] ) );
		self::assertSame( ['PUT', 'name=Carol'], [$put['method'], $put['body']] );

		$delete	= $this->decode( $client->delete( '/users/1' ) );
		self::assertSame( ['DELETE', ''], [$delete['method'], $delete['body']] );
	}

	public function testBasicAuthIsSentInAuthorizationHeaderOnly(): void
	{
		$client	= new Client( self::$baseUri );
		$client->setBasicAuth( 'user', 'password' );

		$headers	= $this->decode( $client->get( '/' ) )['headers'];
		self::assertSame( 'Basic '.base64_encode( 'user:password' ), $headers['authorization'] ?? NULL );
		self::assertArrayNotHasKey( 'authentication', $headers );
	}

	public function testObjectsInPhpResponsesAreNotInstantiated(): void
	{
		$client	= new Client( self::$baseUri );
		$client->expectFormat( 'PHP' );

		$response	= $client->get( '/object' );
		self::assertIsArray( $response );
		$data	= $response['data'];
		self::assertIsArray( $data );
		self::assertSame( 1, $data['value'] );
		self::assertInstanceOf( __PHP_Incomplete_Class::class, $data['object'] );
	}

	public function testTimeoutsAreSetByDefaultAndCanBeOverridden(): void
	{
		self::assertSame( [10, 60], $this->getTimeouts() );
		self::assertSame( [2, 0], $this->getTimeouts( [CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 0] ) );
	}

	public function testExceededTimeoutThrowsRequestExceptionAndClientStaysUsable(): void
	{
		$client	= new Client( self::$baseUri, [CURLOPT_TIMEOUT_MS => 200] );
		try{
			$client->get( '/slow' );
			self::fail( 'Expected timeout' );
		}
		catch( RequestException $e ){
			self::assertSame( CURLE_OPERATION_TIMEDOUT, $e->getCode() );
			self::assertStringEndsWith( '/slow', $e->getResource() );
		}

		//  the test server handles one request at a time, so wait for the end of the slow one
		usleep( 600000 );
		self::assertSame( '/', $this->decode( $client->get( '/' ) )['uri'] );
	}

	/**
	 *	@param	array<int,int>	$options
	 *	@return	array{mixed,mixed}	Timeouts of connection and request
	 */
	private function getTimeouts( array $options = [] ): array
	{
		$client	= new class( self::$baseUri, $options ) extends Client {
			public function readCurlOption( int $key ): mixed
			{
				return $this->getCurlOption( $key );
			}
		};
		return [$client->readCurlOption( CURLOPT_CONNECTTIMEOUT ), $client->readCurlOption( CURLOPT_TIMEOUT )];
	}

	/**
	 *	@param	object|array<array-key,mixed>|string	$response
	 *	@return	array{method:string,uri:string,body:string,headers:array<string,string>}
	 */
	private function decode( object|array|string $response ): array
	{
		self::assertIsString( $response );
		/** @var array{method:string,uri:string,body:string,headers:array<string,string>} $request */
		$request	= json_decode( $response, TRUE, 512, JSON_THROW_ON_ERROR );
		return $request;
	}
}
