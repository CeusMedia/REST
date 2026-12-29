<?php
declare(strict_types=1);

namespace CeusMedia\REST\Server\Response;

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\Common\Net\HTTP\Response\Sender as ResponseSender;

/**
 * Emits a prepared HTTP response through the common HTTP integration.
 */
class ResponseEmitter
{
	public function emit( HttpResponse $response ): void
	{
		ResponseSender::sendResponse( $response, NULL, FALSE );
	}
}