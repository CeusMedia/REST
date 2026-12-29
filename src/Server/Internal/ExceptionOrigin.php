<?php
declare(strict_types=1);

/**
 *	Tells exceptions of the application from those of packages.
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

use CeusMedia\REST\Server\Response\PublicMessageInterface;
use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Throwable;

/**
 *	Tells exceptions created by the application from those created within installed packages.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_Internal
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2026 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
final class ExceptionOrigin
{
	/**
	 *	Tells whether the message is meant for clients: not if the exception was created within an installed package,
	 *	e.g. an HTTP client reporting a 404 of an internal service, including its URL.
	 */
	public static function hasPublicMessage( Throwable $exception ): bool
	{
		if( $exception instanceof PublicMessageInterface )
			return TRUE;
		$file	= self::getOriginFile( $exception );
		$library	= dirname( __DIR__, 2 ).DIRECTORY_SEPARATOR;
		//  the client reports responses of other services
		if( $library.'Client.php' === $file || str_starts_with( $file, $library.'Client'.DIRECTORY_SEPARATOR ) )
			return FALSE;
		//  this library is an installed package itself
		if( str_starts_with( $file, $library ) )
			return TRUE;
		return !self::isWithinPackage( $file );
	}

	/**
	 *	Tells whether a file belongs to an installed package: located in the vendor folder of Composer or in a folder
	 *	linked from there, e.g. by repositories of type "path". PHP reports the real path of files, without links.
	 *	The innermost folder decides, since an application can be located within a package, e.g. as its demo.
	 */
	private static function isWithinPackage( string $file ): bool
	{
		if( !class_exists( ClassLoader::class, FALSE ) )
			return FALSE;
		$applications	= [];
		$packages		= array_keys( ClassLoader::getRegisteredLoaders() );
		//  Composer 2 only
		if( class_exists( InstalledVersions::class ) )
			foreach( InstalledVersions::getAllRawData() as $installed ){
				$applications[]	= $installed['root']['install_path'];
				//  the application is listed as package, too
				unset( $installed['versions'][$installed['root']['name']] );
				foreach( $installed['versions'] as $package )
					$packages[]	= $package['install_path'] ?? '';
			}
		$packageDepth	= self::getDepthOfInnermostFolder( $file, $packages );
		return $packageDepth > 0 && $packageDepth >= self::getDepthOfInnermostFolder( $file, $applications );
	}

	/**
	 *	@param	array<int,string>	$folders
	 *	@return	int		Length of the longest real path containing the file, 0 if there is none
	 */
	private static function getDepthOfInnermostFolder( string $file, array $folders ): int
	{
		$depth	= 0;
		foreach( $folders as $folder ){
			//  realpath() resolves an empty path to the current folder and warns about folders excluded by open_basedir
			$realPath	= '' !== $folder ? @realpath( $folder ) : FALSE;
			if( FALSE !== $realPath && str_starts_with( $file, rtrim( $realPath, DIRECTORY_SEPARATOR ).DIRECTORY_SEPARATOR ) )
				$depth	= max( $depth, strlen( $realPath ) );
		}
		return $depth;
	}

	/**
	 *	Returns the file which created the exception.
	 *	Exceptions of CeusMedia/Common created by their static method create() name the entry script instead,
	 *	so the call of this method is looked up in the trace.
	 */
	private static function getOriginFile( Throwable $exception ): string
	{
		$file		= $exception->getFile();
		$isSearching	= FALSE;
		foreach( $exception->getTrace() as $frame ){
			if( 'create' === $frame['function'] && is_a( $exception, $frame['class'] ?? '' ) )
				$isSearching	= TRUE;
			else if( !$isSearching )
				break;
			//  calls by PHP functions, e.g. array_map(), have no file: use the one calling this function
			if( isset( $frame['file'] ) ){
				$file			= $frame['file'];
				$isSearching	= FALSE;
			}
		}
		return $file;
	}
}
