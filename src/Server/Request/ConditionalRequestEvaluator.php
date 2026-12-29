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
use DateTimeImmutable;
use DateTimeZone;

/**
 *	Evaluates HTTP validators for conditional GET and HEAD requests.
 *
 *	@category		Library
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class ConditionalRequestEvaluator
{
	/**
	 *	Appends the format to the response ETag, e.g. "v1" => "v1-json", since formats of the same URL
	 *	are different representations and must not share an entity tag. Malformed tags are left as they are.
	 *	@param	HttpResponse	$response
	 *	@param	FormatInterface	$format
	 *	@return	void
	 */
	public function addFormatToETag( HttpResponse $response, FormatInterface $format ): void
	{
		$etag	= $this->getResponseHeaderValue( $response, 'ETag' );
		if( NULL === $etag || 1 !== preg_match( '~^(?:W/)?"[^"]*"$~D', $etag ) )
			return;
		$suffix	= ltrim( $format->getExtension(), '.' );
		//  own formats may have no extension
		if( '' === $suffix )
			$suffix	= $format->getMimeTypes()[0] ?? '';
		if( '' !== $suffix )
			$response->setHeader( 'ETag', substr( $etag, 0, -1 ).'-'.$suffix.'"' );
	}

	/**
	 *	Checks whether a successful GET or HEAD response matches the request validators.
	 *	If-None-Match takes precedence over If-Modified-Since and uses weak comparison.
	 *	@return	bool
	 */
	public function isNotModified(
		HttpRequest $request,
		HttpResponse $response,
		int $status
	): bool
	{
		if( !in_array( $request->getMethod()->get(), ['GET', 'HEAD'], TRUE ) || 200 !== $status )
			return FALSE;

		$ifNoneMatch	= $this->getRequestHeaderValue( $request, 'If-None-Match' );
		if( NULL !== $ifNoneMatch )
			return $this->matchesIfNoneMatch( $ifNoneMatch, $this->getResponseHeaderValue( $response, 'ETag' ) );

		$ifModifiedSince	= $this->getRequestHeaderValue( $request, 'If-Modified-Since' );
		$lastModified		= $this->getResponseHeaderValue( $response, 'Last-Modified' );
		if( NULL === $ifModifiedSince || NULL === $lastModified )
			return FALSE;

		$modifiedAt	= $this->parseHttpDate( $lastModified );
		$since		= $this->parseHttpDate( $ifModifiedSince );
		return NULL !== $modifiedAt && NULL !== $since && $modifiedAt <= $since;
	}

	/**
	 *	Matches an If-None-Match list against a response ETag using weak comparison.
	 *	@param	string		$header
	 *	@param	string|NULL	$etag
	 *	@return	bool
	 */
	public function matchesIfNoneMatch( string $header, ?string $etag ): bool
	{
		if( '*' === trim( $header ) )
			return TRUE;
		if( 1 !== preg_match( '~^\s*(?:W/)?"[\x21\x23-\x7E\x80-\xFF]*"(?:\s*,\s*(?:W/)?"[\x21\x23-\x7E\x80-\xFF]*")*\s*$~D', $header ) )
			return FALSE;
		if( 0 === preg_match_all( '/(?:^|,)\s*((?:W\\/)?"[\x21\x23-\x7E\x80-\xFF]*")\s*(?=,|$)/', $header, $matches ) )
			return FALSE;
		foreach( $matches[1] as $candidate ){
			if( NULL === $etag )
				continue;
			if( str_starts_with( $candidate, 'W/' ) )
				$candidate	= substr( $candidate, 2 );
			if( str_starts_with( $etag, 'W/' ) )
				$etag	= substr( $etag, 2 );
			if( $candidate === $etag )
				return TRUE;
		}
		return FALSE;
	}

	/**
	 *	Reads and combines request header fields with the same name.
	 *	@param	string	$name
	 *	@return	string|NULL
	 */
	public function getRequestHeaderValue( HttpRequest $request, string $name ): ?string
	{
		$headers	= $request->getHeadersByName( $name );
		if( $headers instanceof HeaderField )
			$headers	= [$headers];
		if( !is_array( $headers ) || [] === $headers )
			return NULL;
		$values	= [];
		foreach( $headers as $header ){
			$value	= $header->getValue();
			if( is_string( $value ) )
				$values[]	= $value;
		}
		return [] === $values ? NULL : implode( ', ', $values );
	}

	/**
	 *	Parses an IMF-fixdate HTTP date and rejects normalized or malformed input.
	 *	@param	string	$value
	 *	@return	int|NULL
	 */
	public function parseHttpDate( string $value ): ?int
	{
		$value	= trim( $value );
		$date	= DateTimeImmutable::createFromFormat( '!'.DATE_RFC7231, $value, new DateTimeZone( 'GMT' ) );
		if( FALSE === $date )
			return NULL;
		$errors	= DateTimeImmutable::getLastErrors();
		if( is_array( $errors ) && ( 0 !== $errors['warning_count'] || 0 !== $errors['error_count'] ) )
			return NULL;
		if( $date->format( DATE_RFC7231 ) !== $value )
			return NULL;
		return $date->getTimestamp();
	}

	private function getResponseHeaderValue( HttpResponse $response, string $name ): ?string
	{
		if( !$response->hasHeader( $name ) )
			return NULL;
		$field	= $response->getHeader( $name, TRUE );
		if( !$field instanceof HeaderField )
			return NULL;
		$value	= $field->getValue();
		return is_string( $value ) ? $value : NULL;
	}
}