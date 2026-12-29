<?php
declare(strict_types=1);

/**
 *	Stores failed attempts in Redis.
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
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */

namespace CeusMedia\REST\Server\AccessCheck;

use Redis;
use RuntimeException;

/**
 *	Stores failures for FailureLimit in Redis, using scripts since these are run atomically.
 *	Needs PHP extension redis. Pass a connected client.
 *	If Redis is not available, exceptions are thrown, so requests are not handled without protection.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_AccessCheck
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class RedisFailureStore implements FailureStoreInterface
{
	/**
	 *	Hash fields: failures, open (attempts), token (changes with every new hash, so late requests do not settle
	 *	attempts of others). Returns the token or the seconds to wait: 1 if open attempts may be dropped soon.
	 */
	private const string SCRIPT_RESERVE	= <<<'LUA'
		local failures	= tonumber(redis.call('HGET', KEYS[1], 'failures') or '0')
		local open	= tonumber(redis.call('HGET', KEYS[1], 'open') or '0')
		if failures >= tonumber(ARGV[1]) then
			return math.max(1, redis.call('TTL', KEYS[1]))
		end
		if failures + open >= tonumber(ARGV[1]) then
			return 1
		end
		if redis.call('EXISTS', KEYS[1]) == 0 then
			redis.call('HSET', KEYS[1], 'token', ARGV[3])
			redis.call('EXPIRE', KEYS[1], ARGV[2])
		end
		redis.call('HINCRBY', KEYS[1], 'open', 1)
		return redis.call('HGET', KEYS[1], 'token')
		LUA;

	private const string SCRIPT_SETTLE	= <<<'LUA'
		if redis.call('HGET', KEYS[1], 'token') == ARGV[1] then
			redis.call('HINCRBY', KEYS[1], 'open', -1)
		end
		if ARGV[3] == '1' then
			if redis.call('EXISTS', KEYS[1]) == 0 then
				redis.call('HSET', KEYS[1], 'token', ARGV[4])
			end
			if redis.call('HINCRBY', KEYS[1], 'failures', 1) == 1 then
				redis.call('EXPIRE', KEYS[1], ARGV[2])
			end
		elseif tonumber(redis.call('HGET', KEYS[1], 'open') or '0') < 1
			and tonumber(redis.call('HGET', KEYS[1], 'failures') or '0') < 1 then
			redis.call('DEL', KEYS[1])
		end
		return 1
		LUA;

	/**
	 *	@param	Redis	$redis		Connected client
	 *	@param	string	$prefix		Prefix of keys, to separate applications sharing a database
	 */
	public function __construct( protected Redis $redis, protected string $prefix = '' )
	{
	}

	public function reserve( string $key, int $limit, int $period ): string|int
	{
		$result	= $this->run( self::SCRIPT_RESERVE, $key, [(string) $limit, (string) $period, bin2hex( random_bytes( 8 ) )] );
		if( !is_string( $result ) && !is_int( $result ) )
			throw new RuntimeException( 'Unexpected response of Redis' );
		return $result;
	}

	public function settle( string $key, string $token, int $period, bool $isFailure ): void
	{
		$this->run( self::SCRIPT_SETTLE, $key, [$token, (string) $period, $isFailure ? '1' : '0', bin2hex( random_bytes( 8 ) )] );
	}

	/**
	 *	@param		list<string>	$arguments
	 */
	private function run( string $script, string $key, array $arguments ): mixed
	{
		$this->redis->clearLastError();
		//  suffix: values stored by a PSR-16 cache have another type
		$result	= $this->redis->eval( $script, [$this->prefix.$key.'.attempts', ...$arguments], 1 );
		$error	= $this->redis->getLastError();
		if( NULL !== $error )
			throw new RuntimeException( 'Redis failed: '.$error );
		return $result;
	}
}
