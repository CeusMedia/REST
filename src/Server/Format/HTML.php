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
 *	@package		CeusMedia_REST_Server_Format
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
namespace CeusMedia\REST\Server\Format;

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\Common\Renderable;
use CeusMedia\Common\UI\HTML\Tag;
use RuntimeException;
use Stringable;

/**
 *	Sends content as HTML. All content is escaped, since it may contain user input,
 *	except HTML given explicitly as RawHtml or as HTML tag object.
 *
 *	@category		Library
 *	@package		CeusMedia_REST_Server_Format
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2007-2023 Christian Würker
 *	@license		http://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/REST
 */
class HTML extends AbstractFormat implements FormatInterface
{
	/** @var string $contentType */
	public string $contentType	= 'text/html';

	/** @var string $extension */
	public string $extension	= '.html';

	public array $mimeTypes		= ['text/html'];

	/**
	 *	@param		HttpResponse							$response
	 *	@param		object|array|string|int|float|bool		$content
	 *	@return		string
	 *	@throws		RuntimeException	if content is not representable as string
	 */
	public function transform( HttpResponse $response, object|array|string|int|float|bool $content ): string
	{
		$html	= $this->toHtml( $content );
		$response->addHeaderPair( 'Content-Type', $this->contentType );
		return $html;
	}

	protected function flattenArray( array $array ): string
	{
		return implode( '', array_map( $this->toHtml( ... ), $array ) );
	}

	/**
	 *	@param		mixed		$content	Result of a controller or a part of it, arbitrary by design
	 *	@throws		RuntimeException	if content is not representable as string
	 */
	private function toHtml( mixed $content ): string
	{
		//  other Renderable classes are no proof of safe HTML, e.g. ADT\URL renders a plain URL
		if( $content instanceof RawHtml || $content instanceof Tag )
			return $content->render();
		if( is_array( $content ) )
			return $this->flattenArray( $content );
		if( $content instanceof Renderable )
			$content	= $content->render();
		if( NULL !== $content && !is_scalar( $content ) && !$content instanceof Stringable )
			throw new RuntimeException( 'Content could not be transformed to string' );
		return htmlspecialchars( (string) $content, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}
}
