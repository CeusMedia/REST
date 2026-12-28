<?php
declare(strict_types=1);

/**
 *	...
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

namespace CeusMedia\REST\Server\Internal;

/**
 *	Combines configured server options with user-provided overrides.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class OptionsMerger
{
	/**
	 *	Recursively merges overrides without converting scalar values into arrays.
	 *	@param	array<array-key,mixed>	$defaults
	 *	@param	array<array-key,mixed>	$overrides
	 *	@return	array<array-key,mixed>
	 */
	public static function merge( array $defaults, array $overrides ): array
	{
		$merged	= $defaults;
		foreach( $overrides as $key => $value ){
			$isNested		= is_array( $value ) && isset( $merged[$key] ) && is_array( $merged[$key] );
			$merged[$key]	= $isNested ? self::merge( $merged[$key], $value ) : $value;
		}
		return $merged;
	}
}