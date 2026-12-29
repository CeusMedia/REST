<?php
declare(strict_types=1);

use CeusMedia\Cache\Adapter\Memory as MemoryCache;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\REST\Server\AccessCheck\AtomicIncrementCacheInterface;
use CeusMedia\REST\Server\AccessCheck\FailureLimit;
use CeusMedia\REST\Server\AccessCheck\FailureStoreInterface;
use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;

/**
 *	FailureLimit: counts failed responses per IP and group, denies after the limit.
 */
class FailureLimitTest extends TestCase
{
	private int $now	= 1_000_000_000;

	public function testDeniesAfterLimitUntilPeriodOfFirstFailureIsOver(): void
	{
		$check	= $this->createCheck( ['auth' => [3, 900]] );
		$route	= $this->route( 'auth' );
		$a		= $this->requestFrom( '198.51.100.1' );

		$this->recordFailures( $check, $a, $route, 3, 100 );
		$denied	= $check->check( $a, $route );
		self::assertSame( 429, $denied->getStatus() );
		self::assertSame( ['Retry-After' => '700'], $denied->getHeaders(), 'period counts from the first failure' );
		self::assertTrue( $check->check( $this->requestFrom( '198.51.100.2' ), $route )->isAllowed(), 'other IP' );

		$this->now	+= 700;
		self::assertTrue( $check->check( $a, $route )->isAllowed(), 'period over' );
		$this->recordFailures( $check, $a, $route, 1 );
		self::assertTrue( $check->check( $a, $route )->isAllowed(), 'counting starts again' );
	}

	public function testOnlyFailureStatusesCount(): void
	{
		$check	= $this->createCheck( ['auth' => [1, 60]], [401, 422] );
		$route	= $this->route( 'auth' );
		$a		= $this->requestFrom( '198.51.100.1' );
		foreach( [200, 201, 204, 403, 429, 500] as $status )
			$check->observeResponse( $a, $route, $status );
		self::assertTrue( $check->check( $a, $route )->isAllowed() );
		$check->observeResponse( $a, $route, 422 );
		self::assertSame( 429, $check->check( $a, $route )->getStatus() );
	}

	public function testSuccessDoesNotReset(): void
	{
		$check	= $this->createCheck( ['auth' => [2, 60]] );
		$route	= $this->route( 'auth' );
		$a		= $this->requestFrom( '198.51.100.1' );
		$check->observeResponse( $a, $route, 401 );
		$check->observeResponse( $a, $route, 200 );
		$check->observeResponse( $a, $route, 401 );
		self::assertSame( 429, $check->check( $a, $route )->getStatus() );
	}

	public function testRoutesWithoutGroupAreNotCounted(): void
	{
		$check	= $this->createCheck( ['auth' => [1, 60]] );
		$a		= $this->requestFrom( '198.51.100.1' );
		$free	= new Route( '/data', 'GET' );
		$this->recordFailures( $check, $a, $free, 5 );
		self::assertTrue( $check->check( $a, $free )->isAllowed() );
		$unknown	= $this->route( 'other' );
		$this->recordFailures( $check, $a, $unknown, 5 );
		self::assertTrue( $check->check( $a, $unknown )->isAllowed(), 'unknown group' );
		self::assertTrue( $check->check( $a, $this->route( 'auth' ) )->isAllowed(), 'groups are separate' );
	}

	public function testOpenAttemptsCountWithStore(): void
	{
		$store	= $this->createStore();
		$check	= new FailureLimit( $store, ['auth' => [2, 60]] );
		$route	= $this->route( 'auth' );
		$requests	= [];
		for( $i = 0; $i < 3; $i++ )
			$requests[]	= $this->requestFrom( '198.51.100.1' );

		self::assertTrue( $check->check( $requests[0], $route )->isAllowed() );
		self::assertTrue( $check->check( $requests[1], $route )->isAllowed() );
		$denied	= $check->check( $requests[2], $route );
		self::assertSame( 429, $denied->getStatus(), 'both attempts are open' );
		self::assertSame( ['Retry-After' => '7'], $denied->getHeaders() );

		$check->observeResponse( $requests[2], $route, 429 );
		self::assertSame( [2, 0], [$store->open, $store->failures], 'denied request does not settle attempts of others' );
		$check->observeResponse( $requests[0], $route, 200 );
		$check->observeResponse( $requests[1], $route, 401 );
		self::assertSame( [0, 1], [$store->open, $store->failures] );
		$check->observeResponse( $requests[1], $route, 200 );
		self::assertSame( [0, 1], [$store->open, $store->failures], 'settled once only' );
		self::assertTrue( $check->check( $this->requestFrom( '198.51.100.1' ), $route )->isAllowed() );
	}

	public function testFailureOfFormerCheckCountsWithStore(): void
	{
		$store	= $this->createStore();
		$check	= new FailureLimit( $store, ['auth' => [2, 60]] );
		$check->observeResponse( $this->requestFrom( '198.51.100.1' ), $this->route( 'auth' ), 403 );
		self::assertSame( [0, 1], [$store->open, $store->failures] );
	}

	public function testIpv6ClientsAreCountedByNetwork(): void
	{
		$check	= $this->createCheck( ['auth' => [2, 60]] );
		$route	= $this->route( 'auth' );
		$check->observeResponse( $this->requestFrom( '2001:db8:1:1::1' ), $route, 401 );
		$check->observeResponse( $this->requestFrom( '2001:db8:1:1:ffff::2' ), $route, 401 );
		self::assertSame( 429, $check->check( $this->requestFrom( '2001:db8:1:1::3' ), $route )->getStatus() );
		self::assertTrue( $check->check( $this->requestFrom( '2001:db8:1:2::1' ), $route )->isAllowed(), 'other network' );
	}

	public function testWarnsAboutCacheMadeForRateLimit(): void
	{
		$rateLimitCache	= new class( NULL ) extends MemoryCache implements AtomicIncrementCacheInterface {
			public function increment( string $key, int $ttl ): int
			{
				return 1;
			}
		};
		$request	= $this->requestFrom( '198.51.100.1' );
		$logFile	= (string) tempnam( sys_get_temp_dir(), 'rest-failure-limit-' );
		$errorLog	= ini_set( 'error_log', $logFile );
		try{
			foreach( [$this->createStore(), new MemoryCache( NULL )] as $store )
				( new FailureLimit( $store, ['auth' => [1, 60]] ) )->check( $request, $this->route( 'auth' ) );
			$check	= new FailureLimit( $rateLimitCache, ['auth' => [1, 60]] );
			$check->check( $request, new Route( '/data', 'GET' ) );
			self::assertSame( '', file_get_contents( $logFile ), 'other stores and routes without limit' );

			self::assertTrue( $check->check( $request, $this->route( 'auth' ) )->isAllowed() );
			self::assertStringContainsString( 'use RedisFailureStore', (string) file_get_contents( $logFile ) );
			$check->observeResponse( $request, $this->route( 'auth' ), 401 );
			self::assertSame( 429, $check->check( $request, $this->route( 'auth' ) )->getStatus(), 'still limited' );
		}
		finally{
			ini_set( 'error_log', (string) $errorLog );
			unlink( $logFile );
		}
	}

	public function testRejectsInvalidConfig(): void
	{
		$this->expectException( InvalidArgumentException::class );
		new FailureLimit( new MemoryCache( NULL ), ['auth' => [0, 60]] );
	}

	/** @return FailureStoreInterface&object{open: int, failures: int} */
	private function createStore(): FailureStoreInterface
	{
		return new class implements FailureStoreInterface {
			public int $open		= 0;
			public int $failures	= 0;

			public function reserve( string $key, int $limit, int $period ): string|int
			{
				if( $this->open + $this->failures >= $limit )
					return 7;
				$this->open++;
				return 'token';
			}

			public function settle( string $key, string $token, int $period, bool $isFailure ): void
			{
				$this->open		-= 'token' === $token ? 1 : 0;
				$this->failures	+= $isFailure ? 1 : 0;
			}
		};
	}

	/**
	 *	@param	array<string,array<int,int>>	$limits
	 *	@param	array<int,int>					$statuses
	 */
	private function createCheck( array $limits, array $statuses = [401, 403] ): FailureLimit
	{
		return new FailureLimit( new MemoryCache( NULL ), $limits, $statuses, 'failureLimit', fn(): int => $this->now );
	}

	private function recordFailures( FailureLimit $check, HttpRequest $request, Route $route, int $times, int $secondsBetween = 0 ): void
	{
		for( $i = 0; $i < $times; $i++ ){
			if( $i > 0 )
				$this->now	+= $secondsBetween;
			$check->observeResponse( $request, $route, 401 );
		}
	}

	private function route( string $group ): Route
	{
		return ( new Route( '/login', 'POST' ) )->setMeta( ['failureLimit' => $group] );
	}

	private function requestFrom( string $ip ): HttpRequest
	{
		putenv( 'REMOTE_ADDR='.$ip );
		$request	= ( new HttpRequest() )->fromEnv();
		putenv( 'REMOTE_ADDR' );
		return $request;
	}
}
