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

namespace CeusMedia\REST\Server\Response;

use CeusMedia\Common\Net\HTTP\Header\Field as HeaderField;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\Router\Log;
use InvalidArgumentException;

/**
 *	Configures static response and CORS headers.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server
 *	@author		Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class ResponseHeaderConfigurator
{
	/**
	 *	@param array<string,string>		$responseHeaders
	 *	@param array<array-key,mixed>	$accessControl		CORS settings: allowOrigin, allowMethods, allowHeaders (string or list)
	 */
	public function configure( HttpRequest $request, HttpResponse $response, array $responseHeaders, array $accessControl ): void
	{
		foreach( $responseHeaders as $headerKey => $headerValue )
			$response->addHeaderPair( $headerKey, $headerValue );

		$allowedOrigin	= $this->getAllowedOrigin( $request, $response, $this->getValues( $accessControl, 'allowOrigin' ) );
		//  the other headers have no effect without an allowed origin
		if( NULL === $allowedOrigin )
			return;
		$headers	= [
			'Access-Control-Allow-Origin'	=> $allowedOrigin,
			'Access-Control-Allow-Methods'	=> implode( ',', $this->getValues( $accessControl, 'allowMethods' ) ),
			'Access-Control-Allow-Headers'	=> implode( ',', $this->getValues( $accessControl, 'allowHeaders' ) ),
		];
		foreach( $headers as $headerKey => $headerValue ){
			if( '' === $headerValue )
				continue;
			$response->addHeader( new HeaderField( $headerKey, $headerValue ) );
			Log::debug( '> '.$headerKey.' => '.$headerValue );
		}
	}

	/**
	 *	The header can name one origin only. So of several origins, the one of the request is sent, if it is allowed.
	 *	@param	list<string>	$origins
	 */
	private function getAllowedOrigin( HttpRequest $request, HttpResponse $response, array $origins ): ?string
	{
		if( in_array( '*', $origins, TRUE ) )
			return '*';
		if( count( $origins ) < 2 )
			return $origins[0] ?? NULL;
		//  even if not allowed: caches must not reuse the response for other origins
		$response->addHeaderPair( 'Vary', 'Origin' );
		$origin	= $request->getHeader( 'Origin', FALSE )?->getValue();
		return is_string( $origin ) && in_array( $origin, $origins, TRUE ) ? $origin : NULL;
	}

	/**
	 *	@param	array<array-key,mixed>	$accessControl
	 *	@return	list<string>
	 *	@throws	InvalidArgumentException	If the setting is neither a string nor a list of strings.
	 */
	private function getValues( array $accessControl, string $key ): array
	{
		$setting	= $accessControl[$key] ?? NULL;
		if( NULL === $setting || FALSE === $setting )
			return [];
		$values	= [];
		foreach( is_array( $setting ) ? $setting : [$setting] as $value ){
			if( !is_string( $value ) )
				throw new InvalidArgumentException( 'Option accessControl.'.$key.' must be a string or a list of strings' );
			$value	= trim( $value );
			//  browsers send origins without trailing slash
			if( 'allowOrigin' === $key )
				$value	= rtrim( $value, '/' );
			if( '' !== $value )
				$values[]	= $value;
		}
		return $values;
	}
}
