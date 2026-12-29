<?php
declare(strict_types=1);

use CeusMedia\REST\Server\Controller;

/**
 *	Controller for ServerTest.
 */
class Controller_Errors extends Controller
{
	public function created(): array
	{
		$this->setResponseStatus( 201 )->setResponseHeader( 'Location', '/errors/42' );
		return ['id' => 42];
	}

	public function accepted(): ?array
	{
		$this->setResponseStatus( 202 );
		return NULL;
	}

	public function cached(): array
	{
		$this->setResponseETag( 'v1' )
			->setResponseLastModified( new \DateTimeImmutable( '2015-10-21T07:28:00+00:00' ) )
			->setResponseCacheControl( 'public, max-age=60' );
		return ['version' => 1];
	}

	public function notModified(): array
	{
		$this->setResponseStatus( 304 );
		return ['unchanged' => TRUE];
	}

	public function resetContent(): array
	{
		$this->setResponseStatus( 205 );
		return ['reset' => TRUE];
	}

	public function ok(): array
	{
		return ['ok' => TRUE];
	}

	public function output(): array
	{
		echo 'unexpected output';
		return ['ok' => TRUE];
	}

	public function nothing(): ?array
	{
		return NULL;
	}

	public function notice(): array
	{
		trigger_error( 'just a notice', E_USER_DEPRECATED );
		return ['still' => 'running'];
	}


	public function exception(): array
	{
		throw new RuntimeException( 'secret detail: /srv/app/config.ini' );
	}

	public function outputException(): array
	{
		ob_start();
		echo 'partial output';
		throw new RuntimeException( 'request failed' );
	}

	public function typeError(): array
	{
		return strlen( [] );
	}

	public function clientError(): array
	{
		throw new InvalidArgumentException( 'Field "name" is missing', 422 );
	}

	public function validInput(): array
	{
		return $this->validateInput(
			['name' => 'Eve', 'isAdmin' => TRUE, 'comment' => 'free text'],
			['name' => ['type' => 'string'], 'comment' => [], 'age' => ['type' => 'integer']]
		);
	}

	public function invalidInput(): array
	{
		return $this->validateInput(
			['email' => 'not-an-email'],
			['email' => ['type' => 'email']]
		);
	}
}
