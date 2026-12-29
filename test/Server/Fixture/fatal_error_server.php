<?php
declare(strict_types=1);

/**
 *	Handles one request ending in a fatal PHP error, run as own process by PhpErrorHandlerTest.
 *	Request variables are given by environment.
 */

use CeusMedia\REST\Server;
use CeusMedia\REST\Server\Controller;
use CeusMedia\Router\Route;

//  on CLI this is the path of this file, which would be cut off the request path
$_SERVER['SCRIPT_NAME']	= '/index.php';
putenv( 'SCRIPT_NAME=/index.php' );

require __DIR__.'/../../../vendor/autoload.php';

class Controller_Fatal extends Controller
{
	public function fail(): void
	{
		//  compile error, cannot be caught
		eval( 'function fatalErrorFixture(){} function fatalErrorFixture(){}' );
	}
}

$route	= new Route( '/fatal', 'GET' );
$route->setController( 'Controller_Fatal' );
$route->setAction( 'fail' );

//  exposed message shows the test that the intended error occurred
$server	= new Server( ['exposeErrors' => TRUE] );
$server->getRouter()->addRoute( $route );
$server->handleRequest();
