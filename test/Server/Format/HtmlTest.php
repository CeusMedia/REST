<?php
declare(strict_types=1);

use CeusMedia\Common\ADT\URL;
use CeusMedia\Common\Net\HTTP\Response as HttpResponse;
use CeusMedia\Common\UI\HTML\Tag;
use CeusMedia\REST\Server\Format\HTML as HtmlFormat;
use CeusMedia\REST\Server\Format\JSON as JsonFormat;
use CeusMedia\REST\Server\Format\PHP as PhpFormat;
use CeusMedia\REST\Server\Format\RawHtml;
use CeusMedia\REST\Server\Response\ErrorFormatter;
use PHPUnit\Framework\TestCase;

class HtmlTest extends TestCase
{
	private const string SCRIPT	= '<script>alert("1")</script>';

	private const string ESCAPED	= '&lt;script&gt;alert(&quot;1&quot;)&lt;/script&gt;';

	public function testContentIsEscaped(): void
	{
		$stringable	= new class( self::SCRIPT ) {
			public function __construct( private string $content ) {}

			public function __toString(): string
			{
				return $this->content;
			}
		};
		self::assertSame( self::ESCAPED, $this->transform( self::SCRIPT ) );
		self::assertSame( self::ESCAPED, $this->transform( $stringable ) );
		self::assertSame( '1'.self::ESCAPED.self::ESCAPED, $this->transform( [1, NULL, ['name' => self::SCRIPT, 'text' => $stringable]] ) );
		self::assertSame( '&apos;', $this->transform( "'" ) );
	}

	public function testErrorMessageIsEscaped(): void
	{
		self::assertSame( '404'.self::ESCAPED, $this->transform( ( new ErrorFormatter() )->format( 404, self::SCRIPT ) ) );
	}

	public function testRenderableWithoutHtmlIsEscaped(): void
	{
		$output	= $this->transform( new URL( 'https://example.org/?q='.self::SCRIPT ) );
		self::assertStringStartsWith( 'https://example.org/', $output );
		self::assertStringNotContainsString( '<script', $output );
	}

	public function testExplicitHtmlIsNotEscaped(): void
	{
		self::assertSame( '<h1>Title</h1>', $this->transform( new RawHtml( '<h1>Title</h1>' ) ) );
		self::assertSame( '<h1>Title</h1>&lt;b&gt;', $this->transform( [new RawHtml( '<h1>Title</h1>' ), '<b>'] ) );
		self::assertSame( '<b>Title</b>', $this->transform( new Tag( 'b', 'Title' ) ) );
	}

	public function testOtherFormatsSendRawHtmlAsString(): void
	{
		$content	= new RawHtml( '<b>' );
		self::assertSame( '"<b>"', ( new JsonFormat() )->transform( new HttpResponse(), $content ) );
		self::assertSame( serialize( '<b>' ), ( new PhpFormat() )->transform( new HttpResponse(), $content ) );
	}

	public function testUnrepresentableContentIsRejected(): void
	{
		$this->expectException( RuntimeException::class );
		$this->transform( [new stdClass()] );
	}

	/** @param object|array<array-key,mixed>|string $content */
	private function transform( object|array|string $content ): string
	{
		return ( new HtmlFormat() )->transform( new HttpResponse(), $content );
	}
}
