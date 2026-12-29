<?php
declare(strict_types=1);

/**
 *	Redis cache adapter with atomic rate-limit counter increments.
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
 *	@category	Library
 *	@package	CeusMedia_REST_Server_AccessCheck
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright	2026 Christian Würker
 *	@license	http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link		https://github.com/CeusMedia/REST
 */

namespace CeusMedia\REST\Server\AccessCheck;

use CeusMedia\Cache\Adapter\Redis as RedisCache;
use InvalidArgumentException;
use RedisException;
use RuntimeException;

/**
 *	Redis cache adapter with atomic rate-limit counter increments.
 *	Requires CeusMedia/Cache and the PHP Redis extension.
 */
class RedisRateLimitCache extends RedisCache implements AtomicIncrementCacheInterface
{
	private const INCREMENT_SCRIPT	= "local value = redis.call('INCR', KEYS[1]); if redis.call('TTL', KEYS[1]) == -1 then redis.call('EXPIRE', KEYS[1], ARGV[1]); end; return value";

	public function increment( string $key, int $ttl ): int
	{
		if( $ttl < 1 )
			throw new InvalidArgumentException( 'TTL must be positive' );
		$this->checkKey( $key );

		try{
			$value	= $this->resource->eval( self::INCREMENT_SCRIPT, [$this->context.$key, $ttl], 1 );
		}
		catch( RedisException $exception ){
			throw new RuntimeException( 'Failed to increment Redis rate limit counter', 0, $exception );
		}

		if( !is_int( $value ) || $value < 1 )
			throw new RuntimeException( 'Redis returned an invalid rate limit counter' );
		return $value;
	}
}