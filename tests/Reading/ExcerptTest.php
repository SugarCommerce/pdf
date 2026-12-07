<?php
/**
 * The first pages of a PDF as a file of their own.
 *
 * Over the stamping corpus -- this library's files, Quartz's, qpdf's
 * object streams, linearised and turned files, and the hand-built shapes
 * -- each excerpt must read back with the pages asked for, say on each
 * page what the original's page said, pass `qpdf --check`, and hold
 * nothing of the pages left out.
 *
 * @package SugarCommerce\Pdf
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Tests\Reading;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Pdf\Excerpting\Excerpt;
use SugarCommerce\Pdf\Excerpting\Refused;
use SugarCommerce\Pdf\Reading\Reader as PdfReader;
use SugarCommerce\Pdf\Reading\Unreadable;
use SugarCommerce\Pdf\Tests\Support\Corpus;
use SugarCommerce\Pdf\Tests\Support\Reader;

/**
 * Class ExcerptTest
 */
final class ExcerptTest extends TestCase {

	/** Files made in a test, removed after it. */
	private array $made = array();

	protected function tearDown(): void {
		foreach ( $this->made as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
	}

	/**
	 * Every PDF in the corpus, by name.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function corpus(): array {
		return StampingTest::corpus();
	}

	#[DataProvider( 'corpus' )]
	public function test_the_first_pages_say_what_they_said( string $original ): void {
		$total = count( ( new PdfReader( $this->file( $original ) ) )->pages() );
		$take  = max( 1, min( 2, $total - 1 ) );

		[ $result, $excerpt ] = $this->excerpt( $original, $take );

		$this->assertSame( $take, $result->pages );
		$this->assertSame( $total, $result->total );
		$this->assertSame( strlen( $excerpt ), $result->bytes );
		$this->assertCount( $take, ( new PdfReader( $this->file( $excerpt ) ) )->pages() );

		$tool = Reader::tool( 'pdftotext' );

		for ( $page = 1; $page <= $take; $page++ ) {
			$before = Reader::run( $tool, array( '-f', (string) $page, '-l', (string) $page, '-enc', 'UTF-8' ), $original, array( '-' ) )[1];
			$after  = Reader::run( $tool, array( '-f', (string) $page, '-l', (string) $page, '-enc', 'UTF-8' ), $excerpt, array( '-' ) )[1];

			$this->assertSame( self::said( $before ), self::said( $after ), 'Page ' . $page . ' still says what it said.' );
		}
	}

	#[DataProvider( 'corpus' )]
	public function test_qpdf_finds_the_excerpt_sound( string $original ): void {
		[ , $excerpt ]     = $this->excerpt( $original, 1 );
		[ $code, $output ] = Reader::run( Reader::tool( 'qpdf' ), array( '--check' ), $excerpt );

		$this->assertSame( 0, $code, $output );
		$this->assertStringContainsString( 'No syntax or stream encoding errors found', $output );
	}

	public function test_nothing_of_the_pages_left_out_comes_across(): void {
		$original = Corpus::plain( 6 );

		[ $result, $excerpt ] = $this->excerpt( $original, 2 );

		$this->assertSame( 2, $result->pages );
		$this->assertSame( 6, $result->total );

		$text = Reader::run( Reader::tool( 'pdftotext' ), array( '-enc', 'UTF-8' ), $excerpt, array( '-' ) )[1];

		$this->assertStringContainsString( 'Page 1', $text );
		$this->assertStringContainsString( 'Page 2', $text );

		// Neither the drawing of a later page nor its words, compressed or not.
		foreach ( array( 3, 4, 5, 6 ) as $page ) {
			$this->assertStringNotContainsString( 'Page ' . $page, $text );
			$this->assertStringNotContainsString( '(Page ' . $page . ')', $excerpt );
		}

		$this->assertLessThan( strlen( $original ), strlen( $excerpt ) );
	}

	public function test_a_link_to_a_later_page_does_not_bring_it_across(): void {
		// Page 1 has a link annotation pointing at page 3, and a resource
		// that names page 3 directly.
		$original = Corpus::build(
			array(
				1 => '<< /Type /Catalog /Pages 2 0 R /Outlines 9 0 R >>',
				2 => '<< /Type /Pages /Kids [3 0 R 5 0 R 7 0 R] /Count 3 >>',
				3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 11 0 R >> /Properties << /Odd 7 0 R >> >> /Contents 4 0 R /Annots [10 0 R] >>',
				4 => Corpus::stream( Corpus::drawing( 1 ) ),
				5 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 11 0 R >> >> /Contents 6 0 R >>',
				6 => Corpus::stream( Corpus::drawing( 2 ) ),
				7 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 11 0 R >> >> /Contents 8 0 R >>',
				8 => Corpus::stream( 'BT /F1 14 Tf 72 700 Td (SECRET CHAPTER) Tj ET' ),
				9 => '<< /Type /Outlines /Count 0 >>',
				10 => '<< /Type /Annot /Subtype /Link /Rect [0 0 10 10] /Dest [7 0 R /Fit] >>',
				11 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
			)
		);

		[ , $excerpt ] = $this->excerpt( $original, 1 );

		$this->assertStringNotContainsString( 'SECRET CHAPTER', $excerpt );
		$this->assertStringNotContainsString( '/Annots', $excerpt );
		$this->assertStringNotContainsString( '/Outlines', $excerpt );
		$this->assertStringContainsString( '/Odd null', $excerpt );
		$this->assertCount( 1, ( new PdfReader( $this->file( $excerpt ) ) )->pages() );
	}

	public function test_a_page_keeps_what_it_inherited(): void {
		[ , $excerpt ] = $this->excerpt( Corpus::inherited(), 1 );
		$page          = ( new PdfReader( $this->file( $excerpt ) ) )->pages()[0];

		$this->assertTrue( $page['page']->has( 'Resources' ) );
		$this->assertTrue( $page['page']->has( 'MediaBox' ) );
	}

	public function test_more_pages_than_the_book_has_gives_all_of_it(): void {
		[ $result ] = $this->excerpt( Corpus::plain( 3 ), 20 );

		$this->assertSame( 3, $result->pages );
		$this->assertSame( 3, $result->total );
	}

	public static function refusals(): array {
		return array(
			'not a PDF'                        => array( 'Hello, world.', Unreadable::NOT_PDF ),
			'encrypted, RC4, no user password' => array( (string) file_get_contents( __DIR__ . '/../stamping/encrypted-rc4.pdf' ), Unreadable::ENCRYPTED ),
		);
	}

	#[DataProvider( 'refusals' )]
	public function test_refuses_and_leaves_nothing( string $original, string $reason ): void {
		$source = $this->file( $original );
		$target = $this->path();

		try {
			Excerpt::first( $source, $target, 2 );
			$this->fail( 'It was not refused.' );
		} catch ( Refused $refused ) {
			$this->assertSame( $reason, $refused->reason );
		}

		$this->assertFileDoesNotExist( $target );
	}

	public function test_no_pages_or_the_original_as_its_own_target_is_a_mistake(): void {
		$source = $this->file( Corpus::plain( 2 ) );

		$this->expectException( \InvalidArgumentException::class );

		Excerpt::first( $source, $source, 1 );
	}

	public function test_zero_pages_is_a_mistake(): void {
		$this->expectException( \InvalidArgumentException::class );

		Excerpt::first( $this->file( Corpus::plain( 2 ) ), $this->path(), 0 );
	}

	/**
	 * What a page says, without the complaints poppler prints about a
	 * damaged original.
	 *
	 * @param string $text pdftotext's output.
	 *
	 * @return string
	 */
	private static function said( string $text ): string {
		return trim( (string) preg_replace( '/^(?:Internal Error|Syntax Error|Syntax Warning|Error)\b.*$\R?/m', '', $text ) );
	}

	/**
	 * Excerpt a PDF.
	 *
	 * @param string $original Its bytes.
	 * @param int    $pages    How many pages.
	 *
	 * @return array{0: \SugarCommerce\Pdf\Excerpting\Result, 1: string}
	 */
	private function excerpt( string $original, int $pages ): array {
		$target = $this->path();
		$result = Excerpt::first( $this->file( $original ), $target, $pages );

		return array( $result, (string) file_get_contents( $target ) );
	}

	/**
	 * A PDF's bytes as a file.
	 *
	 * @param string $bytes The bytes.
	 *
	 * @return string
	 */
	private function file( string $bytes ): string {
		$path = $this->path();
		file_put_contents( $path, $bytes );

		return $path;
	}

	/**
	 * A path for a PDF in the package's scratch folder.
	 *
	 * @return string
	 */
	private function path(): string {
		$folder = __DIR__ . '/../.tmp';

		if ( ! is_dir( $folder ) ) {
			mkdir( $folder, 0777, true );
		}

		$path         = $folder . '/' . bin2hex( random_bytes( 8 ) ) . '.pdf';
		$this->made[] = $path;

		return $path;
	}
}
