<?php
declare(strict_types=1);

use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\REST\Server\Format\XML as XmlFormat;
use PHPUnit\Framework\TestCase;

class XmlTest extends TestCase
{
	public function testSendsXml(): void
	{
		$response	= new HttpResponse();
		$xml		= ( new XmlFormat() )->transform( $response, [
			'user'		=> (object) ['name' => 'Eve', 'mail' => NULL],
			'list'		=> [1, 0.1, TRUE, FALSE, []],
			'item'		=> 'a',
			'2 & 3'		=> 'b',
			'xmlns'		=> 'c',
			'a:b'		=> 'd',
		] );
		self::assertSame( 'application/xml', $response->getHeader( 'Content-Type', TRUE )->getValue() );
		self::assertSame( '<?xml version="1.0" encoding="UTF-8"?>'."\n"
			.'<response xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
			.'<user><name>Eve</name><mail xsi:nil="true"/></user>'
			.'<list><item>1</item><item>0.1</item><item>true</item><item>false</item><item/></list>'
			.'<item key="item">a</item><item key="2 &amp; 3">b</item><item key="xmlns">c</item><item key="a:b">d</item>'
			.'</response>'."\n", $xml );
		$this->parse( $xml );
	}

	public function testTextIsEscapedAndSurvivesParsing(): void
	{
		$text	= "<script>alert('x')</script> & \"]]>\" ü €\r\n\tend ";
		$root	= $this->parse( ( new XmlFormat() )->transform( new HttpResponse(), $text ) );
		self::assertSame( $text, $root->textContent );
		self::assertSame( 1, $root->childNodes->length );

		$root	= $this->parse( ( new XmlFormat() )->transform( new HttpResponse(), [$text => 1] ) );
		self::assertSame( $text, $root->getElementsByTagName( 'item' )->item( 0 )?->getAttribute( 'key' ) );
	}

	public function testCharactersInvalidInXmlAreReplaced(): void
	{
		$root	= $this->parse( ( new XmlFormat() )->transform( new HttpResponse(), "a\0b\x1Bc\xFFd" ) );
		self::assertSame( "a\u{FFFD}b\u{FFFD}c\u{FFFD}d", $root->textContent );
	}

	private function parse( string $xml ): DOMElement
	{
		$document	= new DOMDocument();
		self::assertTrue( $document->loadXML( $xml ) );
		self::assertInstanceOf( DOMElement::class, $document->documentElement );
		return $document->documentElement;
	}
}
