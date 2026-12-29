<?php
declare(strict_types=1);

/**
 *	Identifies clients by IP address or network.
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

use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use InvalidArgumentException;

/**
 *	Identifies clients for counters: by IPv4 address or by IPv6 network.
 *	An IPv6 client usually owns a whole /64 network, so it could use a new address for every request.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_Internal
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
final readonly class ClientIdentifier
{
	private const string IPV4_MAPPED_PREFIX	= "\0\0\0\0\0\0\0\0\0\0\xFF\xFF";

	/** Well-known prefix 64:ff9b::/96 of translators (NAT64, RFC 6052) */
	private const string NAT64_PREFIX		= "\x00\x64\xFF\x9B\0\0\0\0\0\0\0\0";

	/**
	 *	@param	int		$ipv6PrefixLength	Leading bits of IPv6 addresses identifying a client
	 */
	public function __construct( private int $ipv6PrefixLength = 64 )
	{
		if( $ipv6PrefixLength < 1 || $ipv6PrefixLength > 128 )
			throw new InvalidArgumentException( 'IPv6 prefix length must be between 1 and 128' );
	}

	/**
	 *	Returns the IPv4 address, the IPv6 network (e.g. "2001:db8::/64") or "unknown".
	 */
	public function identify( HttpRequest $request ): string
	{
		$ip	= $request->getIp();
		if( '' === $ip )
			return 'unknown';
		$binary	= FALSE !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : FALSE;
		if( FALSE === $binary )
			return $ip;
		//  IPv4 clients share one network, if connected by an IPv6 socket, e.g. "::ffff:192.0.2.1",
		//  or by a translator, e.g. "64:ff9b::192.0.2.1"
		if( str_starts_with( $binary, self::IPV4_MAPPED_PREFIX ) || str_starts_with( $binary, self::NAT64_PREFIX ) )
			return implode( '.', array_map( ord( ... ), str_split( substr( $binary, 12 ) ) ) );

		$fullBytes	= intdiv( $this->ipv6PrefixLength, 8 );
		$mask		= str_repeat( "\xFF", $fullBytes );
		if( $fullBytes < 16 )
			$mask	.= chr( 0xFF << ( 8 - $this->ipv6PrefixLength % 8 ) & 0xFF );
		return inet_ntop( $binary & str_pad( $mask, 16, "\0" ) ).'/'.$this->ipv6PrefixLength;
	}
}
