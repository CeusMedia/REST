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
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server\Request;

use CeusMedia\Common\Net\HTTP\Header\Field as HeaderField;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\FormatInterface;
use CeusMedia\Router\Log;
use RuntimeException;

/**
 *	Selects an enabled response format from request preferences.
 *
 *	@category		Library
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class ContentNegotiator
{
	/**
	 *	Indicates whether one URL may be answered in several formats, chosen by the Accept header.
	 *	Not so if the format is selected by path extension or forced.
	 */
	public function dependsOnAcceptHeader( ?FormatInterface $formatByExtension, ?string $forceMimeType ): bool
	{
		return NULL === $formatByExtension && '' === trim( $forceMimeType ?? '' );
	}

	/**
	 *	Adds "Vary: Accept" if the format depends on the Accept header, so caches keep the formats of a URL apart.
	 *	Not needed if the format is selected by path extension or forced. Existing Vary values are kept.
	 *	@param	HttpResponse			$response
	 *	@param	FormatInterface|NULL	$formatByExtension
	 *	@param	string|NULL				$forceMimeType
	 *	@return	void
	 */
	public function addVaryHeader( HttpResponse $response, ?FormatInterface $formatByExtension, ?string $forceMimeType ): void
	{
		if( !$this->dependsOnAcceptHeader( $formatByExtension, $forceMimeType ) )
			return;
		foreach( $response->getHeader( 'Vary', FALSE ) as $header ){
			$value	= $header->getValue();
			if( !is_string( $value ) )
				continue;
			$names	= array_map( static fn( string $name ): string => strtolower( trim( $name ) ), explode( ',', $value ) );
			if( [] !== array_intersect( ['*', 'accept'], $names ) )
				return;
		}
		$response->addHeaderPair( 'Vary', 'Accept' );
	}

	public function getAcceptHeaderValue( HttpRequest $request ): string
	{
		$headers	= $request->getHeadersByName( 'Accept' );
		if( $headers instanceof HeaderField )
			$headers	= [$headers];
		if( !is_array( $headers ) )
			return '';
		$values	= [];
		foreach( $headers as $header ){
			$value	= $header->getValue();
			if( is_string( $value ) )
				$values[]	= $value;
		}
		return implode( ', ', $values );
	}
	/**
	 *	Returns the enabled formats, with the configured default MIME type first.
	 *	@param	array<array-key,FormatInterface>	$formats
	 *	@return	array<int,FormatInterface>
	 */
	public function getFormatsByPreference( array $formats, ?string $defaultMimeType ): array
	{
		$preferred	= [];
		$others		= [];
		foreach( $formats as $format ){
			if( in_array( $defaultMimeType, $format->getMimeTypes(), TRUE ) )
				$preferred[]	= $format;
			else
				$others[]	= $format;
		}
		return array_merge( $preferred, $others );
	}

	/**
	 *	Parses an Accept header into a map of media ranges and qualities,
	 *	sorted by quality, then by specificity (type/subtype before type/* before *\/*), then by position.
	 *	Parameters other than q are ignored.
	 *	@param	string	$header		 e.g. "text/html, application/json;q=0.9, *\/*;q=0.1"
	 *	@return	array<string,float>
	 */
	public function parseAcceptHeader( string $header ): array
	{
		$entries	= [];
		foreach( explode( ',', $header ) as $position => $part ){
			$parameters	= array_map( 'trim', explode( ';', $part ) );
			$mimeType	= strtolower( $parameters[0] );
			array_shift( $parameters );
			if( 1 !== preg_match( '@^[^\s/]+/[^\s/]+$@', $mimeType ) )
				continue;
			$quality	= 1.0;
			foreach( $parameters as $parameter )
				if( 1 === preg_match( '/^q\s*=\s*([01](?:\.\d{0,3})?)$/i', $parameter, $matches ) )
					$quality	= min( 1.0, (float) $matches[1] );
			$specificity	= '*/*' === $mimeType ? 0 : ( str_ends_with( $mimeType, '/*' ) ? 1 : 2 );
			$entries[]	= [$mimeType, $quality, $specificity, $position];
		}
		usort( $entries, static function( array $a, array $b ): int {
			return [$b[1], $b[2], $a[3]] <=> [$a[1], $a[2], $b[3]];
		} );
		$accepts	= [];
		foreach( $entries as [$mimeType, $quality] )
			$accepts[$mimeType]	??= $quality;
		return $accepts;
	}

	/**
	 *	Returns the first enabled format matching the accepted media ranges (including type/* and *\/*).
	 *	Media types with quality 0 are not acceptable.
	 *	@param	array<string,float>		$accepts
	 *	@param	array<int,FormatInterface>	$formatsByPreference
	 *	@return	FormatInterface|NULL
	 */
	public function matchAcceptsWithFormats( array $accepts, array $formatsByPreference ): ?FormatInterface
	{
		$excluded	= array_keys( array_filter( $accepts, static fn( float $quality ): bool => $quality <= 0 ) );
		foreach( $accepts as $range => $quality ){
			if( $quality <= 0 )
				continue;
			foreach( $formatsByPreference as $format ){
				foreach( $format->getMimeTypes() as $mimeType ){
					if( in_array( $mimeType, $excluded, TRUE ) )
						continue;
					$isMatching	= '*/*' === $range || $range === $mimeType
						|| ( str_ends_with( $range, '/*' ) && str_starts_with( $mimeType, substr( $range, 0, -1 ) ) );
					if( $isMatching ){
						Log::debug( '> matched format: '.$mimeType.' by '.$range );
						return $format;
					}
				}
			}
		}
		return NULL;
	}

	/**
	 *	Selects the response format from an extension, forced MIME type or Accept header.
	 *	@param	FormatInterface|NULL	$formatByExtension
	 *	@param	string|NULL			$forceMimeType
	 *	@param	string|NULL			$acceptHeader
	 *	@param	array<array-key,FormatInterface>	$formats
	 *	@param	string|NULL			$defaultMimeType
	 *	@return	FormatInterface
	 *	@throws	RuntimeException with code 406 if no enabled format is acceptable
	 *	@throws	RuntimeException with code 500 if the forced MIME type is unsupported
	 */
	public function negotiate(
		?FormatInterface $formatByExtension,
		?string $forceMimeType,
		?string $acceptHeader,
		array $formats,
		?string $defaultMimeType
	): FormatInterface
	{
		Log::debug( 'REST Server: negotiateResponseFormat' );
		if( NULL !== $formatByExtension ){
			Log::debug( '> format by extension: '.$formatByExtension->getExtension() );
			return $formatByExtension;
		}
		$forceMimeType	= trim( $forceMimeType ?? '' );
		if( '' !== $forceMimeType ){
			Log::debug( '> accepts by force: '.$forceMimeType );
			$format	= $this->matchAcceptsWithFormats(
				[strtolower( $forceMimeType ) => 1.0],
				$this->getFormatsByPreference( $formats, $defaultMimeType )
			);
			if( NULL === $format )
				throw new RuntimeException( 'Forced MIME type "'.$forceMimeType.'" is not supported by an enabled format', 500 );
			return $format;
		}

		$acceptValue	= trim( $acceptHeader ?? '' );
		$accepts		= '' !== $acceptValue ? $this->parseAcceptHeader( $acceptValue ) : ['*/*' => 1.0];
		Log::debug( '> accepts by request: '.json_encode( $accepts ) );
		$format	= $this->matchAcceptsWithFormats( $accepts, $this->getFormatsByPreference( $formats, $defaultMimeType ) );
		if( NULL === $format )
			throw new RuntimeException( 'Not Acceptable', 406 );
		return $format;
	}
}