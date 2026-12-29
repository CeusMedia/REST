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
use CeusMedia\Router\Log;
use CeusMedia\Router\Route;
use Closure;
use InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/**
 *	Limits requests per client IP and group (fixed time windows). The group comes from the route meta
 *	"rateLimit" (e.g. "auth"), otherwise the default group; routes without group are not limited.
 *	Requests without route (404, 405, automatic OPTIONS) have the limit of the default group, but an own counter,
 *	so CORS preflights do not use up the limit of the actual requests.
 *	Counters are kept in any PSR-16 cache (e.g. CeusMedia/Cache adapters Memcache, Redis, Folder).
 *	The client IP respects trusted proxies (CeusMedia/Common Request::setTrustedProxies()).
 *	Caches implementing AtomicIncrementCacheInterface provide native atomic updates; otherwise local PHP
 *	workers serialize updates with a file lock. Shared caches across hosts need atomic increments or a distributed lock.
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

	/**
	 *	@param	CacheInterface							$cache
	 *	@param	array<string,array<int|string,int>>		$limits			Group => [limit, period in seconds] or ['limit' => …, 'period' => …]
	 *	@param	string|NULL								$defaultGroup	Group for routes without meta, NULL: not limited
	 *	@param	string									$metaKey		Route meta key of the group
	 *	@param	(callable(): int)|NULL					$clock			Returns the current Unix time (tests)
	 *	@param	string|NULL								$unroutedGroup	Group for requests without route, NULL: default group
	 */
	public function __construct(
		protected CacheInterface $cache,
		array $limits,
		protected ?string $defaultGroup = NULL,
		protected string $metaKey = 'rateLimit',
		?callable $clock = NULL,
		protected ?string $unroutedGroup = NULL,
	)
	{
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
		$ip		= '' !== $request->getIp() ? $request->getIp() : 'unknown';
		$key	= 'rest.rateLimit.'.$group.$counterSuffix.'.'.$window.'.'.hash( 'sha256', $ip );
		$count	= $this->increment( $key, $period );
		if( $count > $limit ){
			$retryAfter	= ( $window + 1 ) * $period - $now;
			return AccessResult::deny( 429, 'Too Many Requests', ['Retry-After' => (string) max( 1, $retryAfter )] );
		}
		return AccessResult::allow();
	}

	protected function increment( string $key, int $period ): int
	{
		if( $this->cache instanceof AtomicIncrementCacheInterface )
			return $this->cache->increment( $key, $period );

		$lockDirectory	= sys_get_temp_dir().'/ceusmedia-rest-rate-limit-locks';
		if( !is_dir( $lockDirectory ) && !@mkdir( $lockDirectory, 0700 ) && !is_dir( $lockDirectory ) )
			throw new RuntimeException( 'Unable to create rate limit lock directory' );
		$permissions	= fileperms( $lockDirectory );
		if( is_link( $lockDirectory ) || FALSE === $permissions || 0 !== ( $permissions & 0077 ) )
			throw new RuntimeException( 'Unable to create rate limit lock directory' );

		$lockPath	= $lockDirectory.'/'.substr( hash( 'sha256', $key ), 0, 2 ).'.lock';
		$lock		= @fopen( $lockPath, 'c' );
		if( FALSE === $lock )
			throw new RuntimeException( 'Unable to open rate limit lock file' );

		$locked	= FALSE;
		try{
			if( !flock( $lock, LOCK_EX ) )
				throw new RuntimeException( 'Unable to acquire rate limit lock' );
			$locked	= TRUE;

			$stored	= $this->cache->get( $key, 0 );
			//  some cache adapters return strings
			$count	= ( is_int( $stored ) || ( is_string( $stored ) && ctype_digit( $stored ) ) ? (int) $stored : 0 ) + 1;
			$this->cache->set( $key, $count, $period );
			return $count;
		}
		finally{
			if( $locked )
				flock( $lock, LOCK_UN );
			fclose( $lock );
		}
	}
}
