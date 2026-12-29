<?php /** @noinspection PhpMultipleClassDeclarationsInspection */

/**
 *	Sends content as XML.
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
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server\Format;

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use RuntimeException;

/**
 *	Sends content as XML within the root element "response".
 *	Keys become elements. Entries of lists, and keys which are no valid element names, become elements "item":
 *	the latter have the key as attribute "key". NULL is marked by xsi:nil, booleans are "true" and "false".
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_Format
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class XML extends AbstractFormat implements FormatInterface
{
	/** @var string $contentType */
	public string $contentType	= 'application/xml';

	/** @var string $extension */
	public string $extension	= '.xml';

	public array $mimeTypes		= [
		'application/xml',
		'text/xml'
	];

	/**
	 *	@param		HttpResponse							$response
	 *	@param		object|array|string|int|float|bool		$content
	 *	@return		string
	 *	@throws		RuntimeException	if content is nested too deeply or not representable
	 */
	public function transform( HttpResponse $response, object|array|string|int|float|bool $content ): string
	{
		$xml	= $this->buildElement( 'response', ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"', $this->reduceToPublicData( $content ) );
		$response->addHeaderPair( 'Content-Type', $this->contentType );
		return '<?xml version="1.0" encoding="UTF-8"?>'."\n".$xml."\n";
	}

	/**
	 *	@param		string		$attributes		Rendered attributes with leading space
	 *	@param		mixed		$data			Scalar value, NULL or array of these
	 */
	private function buildElement( string $name, string $attributes, mixed $data ): string
	{
		if( NULL === $data )
			return '<'.$name.$attributes.' xsi:nil="true"/>';
		$content	= '';
		if( is_array( $data ) ){
			$isList	= array_is_list( $data );
			foreach( $data as $key => $value ){
				$key	= (string) $key;
				if( $isList )
					$content	.= $this->buildElement( 'item', '', $value );
				//  names starting with "xml" are reserved
				else if( 'item' !== $key && 1 === preg_match( '/^(?!xml)[a-z_][a-z0-9_.-]*$/iD', $key ) )
					$content	.= $this->buildElement( $key, '', $value );
				else
					$content	.= $this->buildElement( 'item', ' key="'.$this->escape( $key ).'"', $value );
			}
		}
		else
			$content	= $this->escape( $this->toString( $data ) );
		return '' === $content ? '<'.$name.$attributes.'/>' : '<'.$name.$attributes.'>'.$content.'</'.$name.'>';
	}

	/**
	 *	Escapes markup and replaces invalid UTF-8 and characters not allowed in XML, e.g. null bytes.
	 */
	private function escape( string $text ): string
	{
		$text	= htmlspecialchars( $text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8' );
		//  parsers would normalize these otherwise
		return strtr( $text, ["\r" => '&#13;', "\n" => '&#10;', "\t" => '&#9;'] );
	}

	/**
	 *	@throws		RuntimeException	if the value is not scalar
	 */
	private function toString( mixed $value ): string
	{
		if( is_bool( $value ) )
			return $value ? 'true' : 'false';
		//  full precision, unlike a string cast
		if( is_float( $value ) && is_finite( $value ) )
			return (string) json_encode( $value );
		if( is_float( $value ) && is_nan( $value ) )
			return 'NaN';
		if( !is_scalar( $value ) )
			throw new RuntimeException( 'Content of type '.get_debug_type( $value ).' is not representable' );
		return (string) $value;
	}
}
