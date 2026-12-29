<?php
declare(strict_types=1);

use CeusMedia\Cache\Adapter\Folder as FolderCache;
use CeusMedia\Cache\Adapter\Memory as MemoryCache;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\REST\Server\AccessCheck\AtomicIncrementCacheInterface;
use CeusMedia\REST\Server\AccessCheck\AuthenticatorInterface;
use CeusMedia\REST\Server\AccessCheck\Origin;
use CeusMedia\REST\Server\AccessCheck\RateLimit;
use CeusMedia\REST\Server\AccessCheck\RouteAccess;
use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;

/**
 *	RouteAccess, RateLimit and Origin.
 */
class NewAccessChecksTest extends TestCase
{
	public function testRouteAccess(): void
	{
		$check	= new RouteAccess( $this->authenticator( [] ), ['full'] );
		$route	= new Route( '/data', 'GET' );
		self::assertSame( 401, $check->check( new HttpRequest(), $route )->getStatus(), 'default roles protect routes' );

		$public	= ( new Route( '/login', 'POST' ) )->setMeta( ['public' => TRUE] );
		self::assertTrue( $check->check( new HttpRequest(), $public )->isAllowed() );

		$check	= new RouteAccess( $this->authenticator( ['setup'] ), ['full'] );
		self::assertSame( 403, $check->check( new HttpRequest(), $route )->getStatus(), 'role missing' );
		$route->setRoles( ['setup', 'full'] );
		self::assertTrue( $check->check( new HttpRequest(), $route )->isAllowed(), 'route roles replace default roles' );

		$open	= new RouteAccess( $this->authenticator( [] ) );
		self::assertTrue( $open->check( new HttpRequest(), new Route( '/x', 'GET' ) )->isAllowed(), 'no roles anywhere: open' );
	}

	public function testRateLimit(): void
	{
		//  20 seconds into a 60 second window (1_000_000_020 is a multiple of 60)
		$now	= 1_000_000_040;
		$check	= new RateLimit( new MemoryCache( NULL ), ['auth' => [3, 60], 'api' => ['limit' => 100, 'period' => 1]], NULL, 'rateLimit', static function() use ( &$now ): int {
			return $now;
		} );
		$route	= ( new Route( '/login', 'POST' ) )->setMeta( ['rateLimit' => 'auth'] );
		$a		= $this->requestFrom( '198.51.100.1' );
		$b		= $this->requestFrom( '198.51.100.2' );

		for( $i = 0; $i < 3; $i++ )
			self::assertTrue( $check->check( $a, $route )->isAllowed() );
		$denied	= $check->check( $a, $route );
		self::assertSame( 429, $denied->getStatus() );
		self::assertSame( ['Retry-After' => '40'], $denied->getHeaders(), 'until the end of the window' );
		self::assertTrue( $check->check( $b, $route )->isAllowed(), 'other IP' );

		$now	+= 40;
		self::assertTrue( $check->check( $a, $route )->isAllowed(), 'next window' );
		self::assertTrue( $check->check( $a, new Route( '/free', 'GET' ) )->isAllowed(), 'no group, no default: not limited' );
	}

	public function testRateLimitOfRequestsWithoutRoute(): void
	{
		$clock	= static fn(): int => 1_000_000_040;
		$limits	= ['api' => [2, 60], 'strict' => [1, 60]];
		$a		= $this->requestFrom( '198.51.100.1' );

		$check	= new RateLimit( new MemoryCache( NULL ), $limits, 'api', 'rateLimit', $clock );
		self::assertTrue( $check->checkUnrouted( $a )->isAllowed() );
		self::assertTrue( $check->checkUnrouted( $a )->isAllowed() );
		self::assertSame( 429, $check->checkUnrouted( $a )->getStatus(), 'limit of default group' );
		self::assertTrue( $check->check( $a, new Route( '/data', 'GET' ) )->isAllowed(), 'own counter' );
		self::assertTrue( $check->checkUnrouted( $this->requestFrom( '198.51.100.2' ) )->isAllowed(), 'other IP' );

		$check	= new RateLimit( new MemoryCache( NULL ), $limits, 'api', 'rateLimit', $clock, 'strict' );
		self::assertTrue( $check->checkUnrouted( $a )->isAllowed() );
		self::assertSame( 429, $check->checkUnrouted( $a )->getStatus(), 'limit of own group' );

		$check	= new RateLimit( new MemoryCache( NULL ), $limits, NULL, 'rateLimit', $clock );
		for( $i = 0; $i < 5; $i++ )
			self::assertTrue( $check->checkUnrouted( $a )->isAllowed(), 'no group: not limited' );
	}

	public function testIpv6ClientsAreCountedByNetwork(): void
	{
		$clock	= static fn(): int => 1_000_000_040;
		$route	= new Route( '/data', 'GET' );
		$check	= new RateLimit( new MemoryCache( NULL ), ['api' => [1, 60]], 'api', 'rateLimit', $clock );
		self::assertTrue( $check->check( $this->requestFrom( '2001:db8:1:1::1' ), $route )->isAllowed() );
		self::assertSame( 429, $check->check( $this->requestFrom( '2001:db8:1:1::2' ), $route )->getStatus() );
		self::assertTrue( $check->check( $this->requestFrom( '2001:db8:1:2::1' ), $route )->isAllowed(), 'other network' );

		$check	= new RateLimit( new MemoryCache( NULL ), ['api' => [1, 60]], 'api', 'rateLimit', $clock, NULL, 48 );
		self::assertTrue( $check->check( $this->requestFrom( '2001:db8:1:1::1' ), $route )->isAllowed() );
		self::assertSame( 429, $check->check( $this->requestFrom( '2001:db8:1:2::1' ), $route )->getStatus(), 'larger network' );
	}

	public function testRateLimitRejectsInvalidConfig(): void
	{
		$this->expectException( InvalidArgumentException::class );
		new RateLimit( new MemoryCache( NULL ), ['auth' => [0, 60]] );
	}

	public function testRateLimitUsesAtomicIncrementCapability(): void
	{
		$cache	= new class( NULL ) extends MemoryCache implements AtomicIncrementCacheInterface {
			public int $incrementCalls	= 0;
			public int $incrementTtl	= 0;
			public int $counter			= 0;

			public function increment( string $key, int $ttl ): int
			{
				$this->incrementCalls++;
				$this->incrementTtl	= $ttl;
				return ++$this->counter;
			}
		};
		$check	= new RateLimit( $cache, ['api' => [1, 60]], NULL, 'rateLimit', static fn(): int => 1_000_000_040 );
		$route	= ( new Route( '/limited', 'GET' ) )->setMeta( ['rateLimit' => 'api'] );
		$request	= $this->requestFrom( '198.51.100.77' );

		self::assertTrue( $check->check( $request, $route )->isAllowed() );
		self::assertSame( 429, $check->check( $request, $route )->getStatus() );
		self::assertSame( 2, $cache->incrementCalls );
		self::assertSame( 60, $cache->incrementTtl );
	}

	public function testRateLimitCountersAreSafeAcrossProcesses(): void
	{
		if( !function_exists( 'pcntl_fork' ) )
			self::markTestSkipped( 'pcntl is required for this concurrency test' );

		$directory	= sys_get_temp_dir().'/rest-rate-limit-'.bin2hex( random_bytes( 8 ) );
		$cachePath	= $directory.'/cache/';
		//  created before, since concurrent workers would fail creating the same folder
		self::assertTrue( mkdir( $cachePath, 0700, TRUE ) );
		$workers	= 6;
		$requests	= 12;
		$now		= 1_000_000_040;
		$pids		= [];

		for( $worker = 0; $worker < $workers; $worker++ ){
			$pid	= pcntl_fork();
			if( -1 === $pid )
				self::fail( 'Unable to start concurrency test worker' );
			if( 0 === $pid ){
				$cache	= new class( $cachePath ) extends FolderCache {
					public function get( string $key, mixed $default = NULL ): mixed
					{
						$value	= parent::get( $key, $default );
						usleep( 10_000 );
						return $value;
					}
				};
				$check	= new RateLimit( $cache, ['test' => [$workers * $requests, 60]], NULL, 'rateLimit', static fn(): int => $now );
				$route	= ( new Route( '/limited', 'GET' ) )->setMeta( ['rateLimit' => 'test'] );
				$request	= $this->requestFrom( '198.51.100.77' );
				for( $i = 0; $i < $requests; $i++ )
					$check->check( $request, $route );
				exit( 0 );
			}
			$pids[]	= $pid;
		}

		$success	= TRUE;
		foreach( $pids as $pid ){
			$status	= 0;
			$waited	= pcntl_waitpid( $pid, $status );
			if( $waited !== $pid || !is_int( $status ) || !pcntl_wifexited( $status ) || 0 !== pcntl_wexitstatus( $status ) )
				$success	= FALSE;
		}

		$cache	= new FolderCache( $cachePath );
		$key	= 'rest.rateLimit.test.'.intdiv( $now, 60 ).'.'.hash( 'sha256', '198.51.100.77' );
		try{
			$count	= $cache->get( $key, 0 );
		}
		finally{
			$cache->clear();
			rmdir( $cachePath );
			rmdir( $directory );
		}

		self::assertTrue( $success, 'workers should not fail while reading or writing the cache' );
		self::assertSame( $workers * $requests, $count, 'concurrent requests must not overwrite each other’s counter updates' );
	}

	public function testRateLimitCountsWithoutLock(): void
	{
		$directory	= sys_get_temp_dir().'/rest-rate-limit-'.bin2hex( random_bytes( 8 ) );
		mkdir( $directory );
		mkdir( $directory.'/open' );
		chmod( $directory.'/open', 0755 );
		mkdir( $directory.'/private', 0700 );
		symlink( $directory.'/private', $directory.'/link' );
		touch( $directory.'/file' );
		$logFile	= $directory.'/log';
		$errorLog	= ini_set( 'error_log', $logFile );
		try{
			foreach( ['private' => FALSE, 'open' => TRUE, 'link' => TRUE, 'file' => TRUE] as $name => $isWarned ){
				file_put_contents( $logFile, '' );
				$check	= new class( $directory.'/'.$name ) extends RateLimit {
					public function __construct( private readonly string $lockDirectory )
					{
						parent::__construct( new MemoryCache( NULL ), ['api' => [1, 60]], 'api', 'rateLimit', static fn(): int => 1_000_000_040 );
					}

					protected function getLockDirectory(): string
					{
						return $this->lockDirectory;
					}
				};
				$request	= $this->requestFrom( '198.51.100.1' );
				self::assertTrue( $check->check( $request, new Route( '/data', 'GET' ) )->isAllowed(), $name );
				self::assertSame( 429, $check->check( $request, new Route( '/data', 'GET' ) )->getStatus(), $name );
				self::assertSame( $isWarned, str_contains( (string) file_get_contents( $logFile ), 'no file lock' ), $name );
			}
			self::assertSame( [], glob( $directory.'/open/*' ), 'folder accessible for others is not used' );
		}
		finally{
			ini_set( 'error_log', (string) $errorLog );
			$lockFiles	= glob( $directory.'/private/*' );
			foreach( [...( FALSE !== $lockFiles ? $lockFiles : [] ), $directory.'/link', $directory.'/file', $logFile] as $file )
				unlink( $file );
			rmdir( $directory.'/private' );
			rmdir( $directory.'/open' );
			rmdir( $directory );
		}
	}

	public function testOrigin(): void
	{
		$check	= new Origin( ['https://partner.example'] );
		$route	= new Route( '/data', 'POST' );
		self::assertTrue( $check->check( $this->request( 'GET', ['Origin' => 'https://evil.example', 'Sec-Fetch-Site' => 'cross-site'] ), $route )->isAllowed(), 'reading is fine' );
		self::assertTrue( $check->check( $this->request( 'POST', [] ), $route )->isAllowed(), 'no browser headers' );
		self::assertTrue( $check->check( $this->request( 'POST', ['Origin' => 'http://app.local:8080', 'Host' => 'app.local:8080', 'Sec-Fetch-Site' => 'same-origin'] ), $route )->isAllowed() );
		self::assertSame( 403, $check->check( $this->request( 'POST', ['Sec-Fetch-Site' => 'cross-site'] ), $route )->getStatus() );
		self::assertSame( 403, $check->check( $this->request( 'DELETE', ['Origin' => 'https://evil.example', 'Host' => 'app.local'] ), $route )->getStatus() );
		self::assertTrue( $check->check( $this->request( 'PUT', ['Origin' => 'https://partner.example', 'Sec-Fetch-Site' => 'cross-site', 'Host' => 'app.local'] ), $route )->isAllowed(), 'allowed origin' );
	}

	/**
	 *	@param	array<int,string>	$roles
	 */
	private function authenticator( array $roles ): AuthenticatorInterface
	{
		return new class( $roles ) implements AuthenticatorInterface {
			/** @param array<int,string> $roles */
			public function __construct( private readonly array $roles )
			{
			}

			public function getRoles( HttpRequest $request ): array
			{
				return $this->roles;
			}
		};
	}

	private function requestFrom( string $ip ): HttpRequest
	{
		putenv( 'REMOTE_ADDR='.$ip );
		$request	= ( new HttpRequest() )->fromEnv();
		putenv( 'REMOTE_ADDR' );
		return $request;
	}

	/**
	 *	@param	array<string,string>	$headers
	 */
	private function request( string $method, array $headers ): HttpRequest
	{
		$request	= new HttpRequest();
		$request->getMethod()->set( $method );
		foreach( $headers as $name => $value )
			$request->addHeaderPair( $name, $value );
		return $request;
	}
}
