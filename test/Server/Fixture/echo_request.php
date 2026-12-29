<?php
declare(strict_types=1);

/**
 *	Router script of the built-in web server, started by ClientTest: answers with the received request.
 */

if( '/object' === $_SERVER['REQUEST_URI'] ){
	echo serialize( ['object' => new ArrayObject( [1] ), 'value' => 1] );
	return;
}
if( '/slow' === $_SERVER['REQUEST_URI'] )
	usleep( 600000 );
echo json_encode( [
	'method'	=> $_SERVER['REQUEST_METHOD'],
	'uri'		=> $_SERVER['REQUEST_URI'],
	'body'		=> file_get_contents( 'php://input' ),
	'headers'	=> array_change_key_case( getallheaders() ),
], JSON_THROW_ON_ERROR );
