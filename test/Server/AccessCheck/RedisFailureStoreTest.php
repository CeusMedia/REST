<?php
declare(strict_types=1);

use CeusMedia\REST\Server\AccessCheck\RedisFailureStore;
use PHPUnit\Framework\TestCase;

/**
 *	Needs PHP extension redis and a server, given by environment variable REST_TEST_REDIS, e.g. "127.0.0.1:6379".
 *	Uses and removes keys with a random prefix only.
 */
class RedisFailureStoreTest extends TestCase
{
	private Redis $redis;

	private RedisFailureStore $store;

	private string $prefix;

	protected function setUp(): void
	{
		$server	= getenv( 'REST_TEST_REDIS' );
		if( !extension_loaded( 'redis' ) || FALSE === $server || '' === $server )
			self::markTestSkipped( 'Needs PHP extension redis and environment variable REST_TEST_REDIS' );
		[$host, $port]	= explode( ':', $server ) + [1 => '6379'];
		$this->redis	= new Redis();
		$this->redis->connect( $host, (int) $port, 2 );
		$this->prefix	= 'rest-test-'.bin2hex( random_bytes( 6 ) ).'.';
		$this->store	= new RedisFailureStore( $this->redis, $this->prefix );
	}

	protected function tearDown(): void
	{
		if( isset( $this->prefix ) )
			$this->redis->del( $this->prefix.'a.attempts', $this->prefix.'b.attempts' );
	}

	public function testOpenAttemptsAndFailuresAreLimited(): void
	{
		$first	= $this->reserve();
		$second	= $this->reserve();
		self::assertSame( 1, $this->store->reserve( 'a', 2, 60 ), 'attempts are open: try again soon' );
		self::assertIsString( $this->store->reserve( 'b', 2, 60 ), 'other key' );

		$this->store->settle( 'a', $first, 60, TRUE );
		$this->store->settle( 'a', $second, 60, FALSE );
		$this->store->settle( 'a', $this->reserve(), 60, TRUE );
		$wait	= $this->store->reserve( 'a', 2, 60 );
		self::assertIsInt( $wait );
		self::assertGreaterThan( 50, $wait, 'limit of failures reached: until end of period' );
	}

	public function testNothingIsLeftWithoutFailures(): void
	{
		$this->store->settle( 'a', $this->reserve(), 60, FALSE );
		self::assertSame( 0, $this->redis->exists( $this->prefix.'a.attempts' ) );
	}

	public function testPeriodStartsWithFirstFailure(): void
	{
		$first	= $this->reserve();
		$this->redis->expire( $this->prefix.'a.attempts', 5 );
		$this->store->settle( 'a', $first, 60, TRUE );
		self::assertGreaterThan( 50, $this->redis->ttl( $this->prefix.'a.attempts' ) );

		$second	= $this->reserve();
		$this->redis->expire( $this->prefix.'a.attempts', 5 );
		$this->store->settle( 'a', $second, 60, TRUE );
		self::assertLessThan( 6, $this->redis->ttl( $this->prefix.'a.attempts' ), 'not extended by further failures' );
	}

	public function testLateRequestDoesNotSettleAttemptsOfOthers(): void
	{
		$late	= $this->reserve();
		$this->redis->del( $this->prefix.'a.attempts' );
		$this->reserve();
		$this->store->settle( 'a', $late, 60, FALSE );
		self::assertSame( '1', $this->redis->hGet( $this->prefix.'a.attempts', 'open' ) );
		$this->store->settle( 'a', $late, 60, TRUE );
		self::assertSame( '1', $this->redis->hGet( $this->prefix.'a.attempts', 'failures' ), 'late failure counts' );
	}

	public function testErrorsAreThrown(): void
	{
		$this->redis->set( $this->prefix.'a.attempts', 'wrong type' );
		$this->expectException( RuntimeException::class );
		$this->store->reserve( 'a', 2, 60 );
	}

	private function reserve(): string
	{
		$token	= $this->store->reserve( 'a', 2, 60 );
		self::assertIsString( $token );
		return $token;
	}
}
