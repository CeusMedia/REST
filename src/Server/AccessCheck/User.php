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
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server\AccessCheck;

use CeusMedia\Common\FS\File\JSON\Reader as JsonReader;
use CeusMedia\Common\Net\HTTP\Request as HttpRequest;
use CeusMedia\HydrogenFramework\Environment as FrameworkEnvironment;
use CeusMedia\REST\Server\Context;
use CeusMedia\Router\Log;

/**
 *	...
 *
 *	@category		Library
 *	@package		CeusMedia_REST
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class User extends AbstractAccessCheck
{
	public function __construct( Context|FrameworkEnvironment $context, array $options = [] )
	{
		$defaultOptions = [
			'filePath'	=> 'users.json',
		];
		parent::__construct( $context, array_merge( $defaultOptions, $options ) );
	}

	/**
	 *	HTTP Basic authentication against a JSON file of users:
	 *	{"name": {"password": "<hash from password_hash()>", "enabled": true}}.
	 *	Plain text passwords still work but are deprecated.
	 *	@param		HttpRequest		$request
	 *	@return		string			Empty if granted, otherwise reason (always the same for the client)
	 *	@phpstan-impure
	 */
	public function perform( HttpRequest $request ): string
	{
		Log::debug( 'AccessCheck: User: perform' );
		$filePath	= $this->options['filePath'];
		if( !is_string( $filePath ) )
			return 'Access denied';
		if( !file_exists( $filePath ) ){
			Log::error( 'AccessCheck: User: users file missing: '.$filePath );
			return 'Access denied';
		}
		$data	= JsonReader::load( $filePath, TRUE );
		if( !is_array( $data ) )
			return 'Access denied';
		/** @var array<string,array{password: string, enabled: bool}> $users */
		$users	= [];
		foreach( $data as $key => $value ){
			if( !is_string( $key ) || !is_array( $value ) )
				continue;
			$password	= $value['password'] ?? '';
			$enabled	= $value['enabled'] ?? TRUE;
			$users[$key]	= [
				'password'	=> is_string( $password ) ? $password : '',
				'enabled'	=> !isset( $value['disabled'] ) && (bool) $enabled,
			];
		}
		$username		= $_SERVER['PHP_AUTH_USER'] ?? '';
		$givenUsername	= trim( is_string( $username ) ? $username : '' );
		$password		= $_SERVER['PHP_AUTH_PW'] ?? '';
		$givenPassword	= is_string( $password ) ? $password : '';
		if( '' === $givenUsername || '' === $givenPassword )
			return 'Access denied';

		$user		= $users[$givenUsername] ?? NULL;
		$stored		= NULL !== $user ? $user['password'] : '';
		$isHash		= NULL !== password_get_info( $stored )['algo'];
		$valid		= !$isHash && '' !== $stored && hash_equals( $stored, $givenPassword );
		if( !$valid ){
			//  verify a hash for unknown users and wrong plain text passwords, too, so the response time
			//  of a failed login does not reveal existing users; only the hash of the user itself grants access
			$hash	= $isHash ? $stored : $this->getReferenceHash( $users );
			$valid	= NULL !== $hash && password_verify( $givenPassword, $hash ) && $isHash;
		}
		if( NULL !== $user && !$isHash && '' !== $stored )
			Log::warn( 'AccessCheck: User: plain text password for "'.$givenUsername.'" is deprecated, use password_hash()' );
		if( NULL === $user || !$user['enabled'] || !$valid ){
			Log::debug( '> Access denied for user: '.$givenUsername );
			return 'Access denied';
		}
		return '';
	}

	/**
	 *	Returns a password hash of the users file, since its algorithm and cost define the time of a hash check.
	 *	Without any hash, all checks are equally fast and there is nothing to conceal.
	 *	@param		array<string,array{password: string, enabled: bool}>	$users
	 *	@return		string|NULL
	 */
	private function getReferenceHash( array $users ): ?string
	{
		foreach( $users as $user )
			if( NULL !== password_get_info( $user['password'] )['algo'] )
				return $user['password'];
		return NULL;
	}
}
