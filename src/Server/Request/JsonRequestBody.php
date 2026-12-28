<?php
declare(strict_types=1);

/**
 *	...
 *
 *	Copyright (c) 2007-2023 Christian Würker (ceusmedia.de)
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
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server\Request;

use InvalidArgumentException;
use JsonException;

/**
 *	Decodes JSON request bodies and reports client errors with HTTP status codes.
 */
class JsonRequestBody
{
	/**
	 *	@param	string|NULL	$contentType
	 *	@return	array<array-key,mixed>
	 *	@throws	InvalidArgumentException	If the body is missing, invalid JSON, or not an object/array.
	 */
	public static function decode( string $body, ?string $contentType, bool $required = TRUE ): array
	{
		if( '' === trim( $body ) ){
			if( !$required )
				return [];
			throw new InvalidArgumentException( 'A JSON request body is required', 400 );
		}
		if( !self::isJsonContentType( $contentType ) )
			throw new InvalidArgumentException( 'Content-Type must be application/json', 415 );

		try{
			$data	= json_decode( $body, TRUE, 512, JSON_THROW_ON_ERROR );
		}
		catch( JsonException $e ){
			throw new InvalidArgumentException( 'Malformed JSON request body', 400, $e );
		}
		if( !is_array( $data ) )
			throw new InvalidArgumentException( 'JSON request body must be an object or array', 400 );
		return $data;
	}

	protected static function isJsonContentType( ?string $contentType ): bool
	{
		if( NULL === $contentType )
			return FALSE;
		$mediaType	= strtolower( trim( explode( ';', $contentType, 2 )[0] ) );
		if( 'application/json' === $mediaType )
			return TRUE;
		return 1 === preg_match( '@^application/[a-z0-9!#$&^_.+-]+\+json$@D', $mediaType );
	}
}