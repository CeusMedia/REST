<?php
declare(strict_types=1);

/**
 *	Rate limit per client IP and route group.
 *
 *	Copyright (c) 2026 Christian Würker (ceusmedia.de)
 *
 *	This program is free software: you can redistribute it and/or modify
 *	it under the terms of the GNU General Public License as published by
 *	the Free Software Foundation, either version 3 of the License, or
 *	(at your option) any later version.
 *
 *	This program is distributed in the hope that it will be useful,
 *	but WITHOUT ANY WARRANTY; without even the implied warranty of
 *	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *	GNU General Public License for more details.
 *
 *	You should have received a copy of the GNU General Public License
 *	along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_AccessCheck
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */

namespace CeusMedia\REST\Server\AccessCheck;

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\REST\Server\Internal\ClientIdentifier;
use CeusMedia\Router\Log;
use CeusMedia\Router\Route;
use Closure;
use InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;

/**
 *	Limits requests per client IP and group (fixed time windows). The group comes from the route meta
 *	"rateLimit" (e.g. "auth"), otherwise the default group; routes without group are not limited.
 *	Requests without route (404, 405, automatic OPTIONS) have the limit of the default group, but an own counter,
 *	so CORS preflights do not use up the limit of the actual requests.
 *	Counters are kept in any PSR-16 cache (e.g. CeusMedia/Cache adapters Memcache, Redis, Folder).
 *	The client IP respects trusted proxies (CeusMedia/Common Request::setTrustedProxies()).
 *	IPv6 clients are identified by their /64 network.
 *	Caches implementing AtomicIncrementCacheInterface provide native atomic updates; otherwise local PHP
 *	workers of the same system user serialize updates with a file lock. Shared caches across hosts need atomic increments or a distributed lock.
 *
 *	Example: new RateLimit( $cache, ['auth' => [10, 60], 'api' => [600, 60]], 'api' )
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_AccessCheck
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class RateLimit implements UnroutedAccessCheckInterface
{
	/** @var array<string,array{limit: int, period: int}> */
	protected array $limits	= [];

	/** @var Closure(): int */
	protected Closure $clock;

	private ClientIdentifier $clientIdentifier;

	/**
	 *	@param	CacheInterface							$cache
	 *	@param	array<string,array<int|string,int>>		$limits			Group => [limit, period in seconds] or ['limit' => …, 'period' => …]
	 *	@param	string|NULL								$defaultGroup	Group for routes without meta, NULL: not limited
	 *	@param	string									$metaKey		Route meta key of the group
	 *	@param	(callable(): int)|NULL					$clock			Returns the current Unix time (tests)
	 *	@param	string|NULL								$unroutedGroup	Group for requests without route, NULL: default group
	 *	@param	int										$ipv6PrefixLength	IPv6 addresses with the same leading bits are one client
	 */
	public function __construct(
		protected CacheInterface $cache,
		array $limits,
		protected ?string $defaultGroup = NULL,
		protected string $metaKey = 'rateLimit',
		?callable $clock = NULL,
		protected ?string $unroutedGroup = NULL,
		int $ipv6PrefixLength = 64,
	)
	{
		$this->clientIdentifier	= new ClientIdentifier( $ipv6PrefixLength );
		foreach( $limits as $group => $limit ){
			$count	= $limit['limit'] ?? $limit[0] ?? 0;
			$period	= $limit['period'] ?? $limit[1] ?? 0;
			if( $count < 1 || $period < 1 )
				throw new InvalidArgumentException( 'Invalid rate limit for group "'.$group.'": limit and period must be positive' );
			$this->limits[$group]	= ['limit' => $count, 'period' => $period];
		}
		$this->clock	= NULL !== $clock ? Closure::fromCallable( $clock ) : static fn(): int => time();
	}

	public function check( HttpRequest $request, Route $route ): AccessResult
	{
		$group	= $route->getMeta( $this->metaKey, $this->defaultGroup );
		return $this->count( $request, is_string( $group ) ? $group : NULL );
	}

	public function checkUnrouted( HttpRequest $request ): AccessResult
	{
		return $this->count( $request, $this->unroutedGroup ?? $this->defaultGroup, '.unrouted' );
	}

	/**
	 *	Counts the request and denies it if the limit of the group is exceeded.
	 *	@param		string		$counterSuffix		Separates counters within a group
	 */
	protected function count( HttpRequest $request, ?string $group, string $counterSuffix = '' ): AccessResult
	{
		if( NULL === $group || '' === $group )
			return AccessResult::allow();
		if( !isset( $this->limits[$group] ) ){
			Log::warn( 'RateLimit: unknown group "'.$group.'", not limited' );
			return AccessResult::allow();
		}
		['limit' => $limit, 'period' => $period]	= $this->limits[$group];
		$now	= ( $this->clock )();
		$window	= intdiv( $now, $period );
		$key	= 'rest.rateLimit.'.$group.$counterSuffix.'.'.$window.'.'.hash( 'sha256', $this->clientIdentifier->identify( $request ) );
		$count	= $this->increment( $key, $period );
		if( $count > $limit ){
			$retryAfter	= ( $window + 1 ) * $period - $now;
			return AccessResult::deny( 429, 'Too Many Requests', ['Retry-After' => (string) max( 1, $retryAfter )] );
		}
		return AccessResult::allow();
	}

	/**
	 *	Increments the counter: atomically if supported by the cache, otherwise protected by a file lock.
	 *	Without lock, the request is still counted, but concurrent requests may exceed the limit.
	 */
	protected function increment( string $key, int $period ): int
	{
		if( $this->cache instanceof AtomicIncrementCacheInterface )
			return $this->cache->increment( $key, $period );

		$lock	= $this->acquireLock( $key );
		if( NULL === $lock ){
			$message	= 'RateLimit: no file lock available in "'.$this->getLockDirectory().'", concurrent requests may exceed the limit';
			Log::warn( $message );
			error_log( $message );
		}
		try{
			$stored	= $this->cache->get( $key, 0 );
			//  some cache adapters return strings
			$count	= ( is_int( $stored ) || ( is_string( $stored ) && ctype_digit( $stored ) ) ? (int) $stored : 0 ) + 1;
			$this->cache->set( $key, $count, $period );
			return $count;
		}
		finally{
			if( NULL !== $lock ){
				flock( $lock, LOCK_UN );
				fclose( $lock );
			}
		}
	}

	/**
	 *	Returns the folder of lock files. Each system user has an own one, since others must not have access.
	 */
	protected function getLockDirectory(): string
	{
		return sys_get_temp_dir().'/ceusmedia-rest-rate-limit-locks-'.$this->getSystemUserId();
	}

	/**
	 *	@return		resource|NULL		Locked file or NULL if locking is not possible
	 */
	private function acquireLock( string $key )
	{
		$directory	= $this->getLockDirectory();
		if( !is_dir( $directory ) && !@mkdir( $directory, 0700 ) && !is_dir( $directory ) )
			return NULL;
		//  temp folders are writable for everybody: do not use a folder prepared by another user
		$permissions	= @fileperms( $directory );
		if( is_link( $directory ) || FALSE === $permissions || 0 !== ( $permissions & 0077 )
			|| @fileowner( $directory ) !== $this->getSystemUserId() )
			return NULL;

		$lock	= @fopen( $directory.'/'.substr( hash( 'sha256', $key ), 0, 2 ).'.lock', 'c' );
		if( FALSE === $lock )
			return NULL;
		if( flock( $lock, LOCK_EX ) )
			return $lock;
		fclose( $lock );
		return NULL;
	}

	/** Returns the ID of the user running this process, which may differ from the owner of the script. */
	private function getSystemUserId(): int
	{
		if( function_exists( 'posix_geteuid' ) )
			return posix_geteuid();
		//  extension posix is optional: new files belong to the user of the process
		$file	= tmpfile();
		$stat	= FALSE !== $file ? fstat( $file ) : FALSE;
		return FALSE !== $stat ? $stat['uid'] : 0;
	}
}
