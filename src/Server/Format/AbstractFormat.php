<?php /** @noinspection PhpMultipleClassDeclarationsInspection */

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
 *	@package		CeusMedia_REST_Server_Format
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server\Format;

use BackedEnum;
use JsonSerializable;
use RuntimeException;
use UnitEnum;

/**
 *	...
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_Format
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */


abstract class AbstractFormat
{
	/** @var string $contentType */
	public string $contentType	= '';

	/** @var string $extension */
	public string $extension	= '';

	/** @var string[] $mimeTypes */
	public array $mimeTypes		= [];

	/**
	 *	@return		string
	 */
	public function getContentType(): string
	{
		return $this->contentType;
	}

	/**
	 *	@return		string
	 */
	public function getExtension(): string
	{
		return $this->extension;
	}

	/**
	 *	@return		string[]
	 */
	public function getMimeTypes(): array
	{
		return $this->mimeTypes;
	}

	/** Maximum nesting of content, like json_encode() – also stops at circular references */
	protected const int MAX_DEPTH	= 512;

	/**
	 *	Reduces content to scalar values and arrays, following the rules of json_encode(): objects are represented by
	 *	jsonSerialize() or their public properties, so protected and private properties never reach the client.
	 *	@param		mixed		$content	Result of a controller, arbitrary by design
	 *	@param		int			$depth
	 *	@return		array<array-key,mixed>|string|int|float|bool|null
	 *	@throws		RuntimeException	if content is nested too deeply or not representable
	 */
	protected function reduceToPublicData( mixed $content, int $depth = 0 ): array|string|int|float|bool|null
	{
		if( NULL === $content || is_scalar( $content ) )
			return $content;
		if( $depth >= static::MAX_DEPTH )
			throw new RuntimeException( 'Content is nested too deeply or contains a circular reference' );
		if( $content instanceof JsonSerializable ){
			$data	= $content->jsonSerialize();
			if( $data !== $content )
				return $this->reduceToPublicData( $data, $depth + 1 );
		}
		if( $content instanceof BackedEnum )
			return $content->value;
		if( $content instanceof UnitEnum || is_resource( $content ) )
			throw new RuntimeException( 'Content of type '.get_debug_type( $content ).' is not representable' );
		if( is_object( $content ) )
			$content	= $this->getPublicProperties( $content );
		$data	= [];
		foreach( (array) $content as $key => $value )
			$data[$key]	= $this->reduceToPublicData( $value, $depth + 1 );
		return $data;
	}

	/**
	 *	@return		array<array-key,mixed>
	 */
	private function getPublicProperties( object $object ): array
	{
		$properties	= get_object_vars( $object );
		//  some internal classes, e.g. DateTime and ArrayObject, provide their data by array cast only;
		//  there, names of protected and private properties start with a null byte
		foreach( (array) $object as $key => $value )
			if( !str_starts_with( (string) $key, "\0" ) && !array_key_exists( $key, $properties ) )
				$properties[$key]	= $value;
		return $properties;
	}
}
