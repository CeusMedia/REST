<?php
declare(strict_types=1);

/**
 *	Atomic storage of failed attempts.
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

/**
 *	Stores failures for FailureLimit, safe for concurrent requests.
 *	An attempt is reserved before the request is handled and settled afterwards. Open attempts count like failures,
 *	so concurrent requests cannot exceed the limit. Each method must be atomic.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_AccessCheck
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
interface FailureStoreInterface
{
	/**
	 *	Reserves an attempt, if failures and open attempts are below the limit.
	 *	@return		string|int		Token of the attempt or, if the limit is reached, seconds to wait
	 */
	public function reserve( string $key, int $limit, int $period ): string|int;

	/**
	 *	Settles a reserved attempt: it becomes a failure or is dropped.
	 *	The period starts with the first failure. A failure counts even if the reservation has expired.
	 */
	public function settle( string $key, string $token, int $period, bool $isFailure ): void;
}
