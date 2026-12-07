<?php
/**
 * Stamping a line on every page of PDFs this library did not write.
 *
 * The corpus is every shape a reader meets: files from this library, from
 * macOS's Quartz, made over by qpdf (object streams, linearised, turned),
 * and built by hand (tests/Support/Corpus.php) -- a hybrid, a file updated
 * twice, pages that inherit their resources and turn, contents of every
 * shape, offsets a few bytes out. Each copy must start with every byte of
 * its original, read back with every page stamped, pass `qpdf --check`
 * where the original did, and still show every page's own text.
 *
 * @package SugarCommerce\Pdf
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Tests\Reading;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Pdf\Document;
use SugarCommerce\Pdf\Models\Color;
use SugarCommerce\Pdf\Models\PageSize;
use SugarCommerce\Pdf\Reading\Reader as PdfReader;
use SugarCommerce\Pdf\Reading\Unreadable;
use SugarCommerce\Pdf\Stamping\Position;
use SugarCommerce\Pdf\Stamping\Refused;
use SugarCommerce\Pdf\Stamping\Result;
use SugarCommerce\Pdf\Stamping\Stamp;
use SugarCommerce\Pdf\Stamping\Stamper;
use SugarCommerce\Pdf\Tests\Support\Corpus;
use SugarCommerce\Pdf\Tests\Support\Fixtures;
use SugarCommerce\Pdf\Tests\Support\Reader;

/**
 * Class StampingTest
 */
final class StampingTest extends TestCase {

	/** What a buyer's copy says. */
	private const string LINE = 'Licensed to Pat Buyer · pat@example.com · Order #1234';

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
		$all = array();

		foreach ( Corpus::all() as $name => $bytes ) {
			$all[ $name ] = array( $bytes );
		}

		foreach ( array( 'long', 'international', 'typeface', 'receipt-logo', 'einvoice-en16931' ) as $golden ) {
			$all[ 'this library: ' . $golden ] = array( (string) file_get_contents( __DIR__ . '/../golden/' . $golden . '.pdf' ) );
		}

		foreach ( array( 'quartz', 'qpdf-object-streams', 'qpdf-linearized', 'qpdf-rotated' ) as $fixture ) {
			$all[ $fixture ] = array( (string) file_get_contents( __DIR__ . '/../stamping/' . $fixture . '.pdf' ) );
		}

		return $all;
	}

	#[DataProvider( 'corpus' )]
	public function test_every_page_is_stamped_and_the_original_is_untouched( string $original ): void {
		[ $result, $copy ] = $this->stamp( $original, new Stamp( self::LINE ) );

		$this->assertStringStartsWith( $original, $copy, 'The original is the copy\'s first bytes.' );
		$this->assertSame( strlen( $original ), $result->original );
		$this->assertSame( strlen( $copy ), $result->bytes );

		$pages = count( ( new PdfReader( $this->file( $original ) ) )->pages() );

		$this->assertSame( $pages, $result->pages );
		$this->assertCount( $pages, ( new PdfReader( $this->file( $copy ) ) )->pages() );

		$tool = Reader::tool( 'pdftotext' );

		for ( $page = 1; $page <= $pages; $page++ ) {
			$before = Reader::run( $tool, array( '-f', (string) $page, '-l', (string) $page, '-enc', 'UTF-8' ), $original, array( '-' ) )[1];
			$after  = Reader::run( $tool, array( '-f', (string) $page, '-l', (string) $page, '-enc', 'UTF-8' ), $copy, array( '-' ) )[1];

			$this->assertStringContainsString( self::LINE, $after, 'Page ' . $page . ' carries the stamp.' );

			// Word for word, in whatever order the extractor reads them
			// once the stamp is among them.
			$this->assertSame( self::words( $before ), self::words( $after, self::LINE ), 'Page ' . $page . ' still says what it said.' );
		}
	}

	#[DataProvider( 'corpus' )]
	public function test_qpdf_finds_the_copy_as_sound_as_the_original( string $original ): void {
		[ , $copy ] = $this->stamp( $original, new Stamp( self::LINE ) );
		$qpdf       = Reader::tool( 'qpdf' );

		[ $before ] = Reader::run( $qpdf, array( '--check' ), $original );
		[ $code, $output ] = Reader::run( $qpdf, array( '--check' ), $copy );

		// No worse; a startxref a few bytes out is even put right.
		$this->assertContains( $code, 0 === $before ? array( 0 ) : array( 0, $before ), $output );

		if ( 0 === $before ) {
			$this->assertStringContainsString( 'No syntax or stream encoding errors found', $output );
			$this->assertStringNotContainsString( 'WARNING', $output );
		}
	}

	/**
	 * The update is written as the original's newest section was: a table
	 * after a table, a stream after a stream.
	 */
	public function test_the_update_is_a_table_or_a_stream_as_the_original_was(): void {
		$table  = Corpus::plain( 2 );
		$stream = Corpus::plain( 2, array( 'xref' => 'stream' ) );

		$after_table  = substr( $this->stamp( $table, new Stamp( self::LINE ) )[1], strlen( $table ) );
		$after_stream = substr( $this->stamp( $stream, new Stamp( self::LINE ) )[1], strlen( $stream ) );

		$this->assertStringContainsString( "\nxref\n", $after_table );
		$this->assertStringContainsString( '/Prev ' . ( strrpos( $table, "\nxref\n" ) + 1 ), $after_table );
		$this->assertStringNotContainsString( '/Type /XRef', $after_table );

		$this->assertStringContainsString( '/Type /XRef', $after_stream );
		$this->assertStringNotContainsString( "\nxref\n", $after_stream );
		$this->assertMatchesRegularExpression( '/\/Prev \d+/', $after_stream );
	}

	/**
	 * Only the pages are written again: a font dictionary they share, the
	 * catalogue and the drawing are left where they are.
	 */
	public function test_only_the_pages_are_written_again(): void {
		$original = Corpus::plain( 3 );
		$update   = substr( $this->stamp( $original, new Stamp( self::LINE ) )[1], strlen( $original ) );

		preg_match_all( '/^(\d+) 0 obj$/m', $update, $written );

		// Pages 5, 7, 9; the font, its transparency, the save and one
		// drawing are new, numbered on from the original's 10.
		$this->assertSame( array( 5, 7, 9, 11, 12, 13, 14 ), array_map( 'intval', $written[1] ) );
	}

	/**
	 * Page by page, along the edge a reader sees at the bottom -- whatever
	 * the page's turn, box or MediaBox origin -- and centred.
	 */
	public function test_the_stamp_is_centred_at_the_foot_of_the_page_as_shown(): void {
		[ , $copy ] = $this->stamp( Corpus::inherited(), new Stamp( self::LINE, margin: 20 ) );

		// Portrait, landscape, then turned 90, 180 and 270: as shown.
		$shown = array( array( 595, 842 ), array( 842, 595 ), array( 842, 595 ), array( 595, 842 ), array( 842, 595 ) );

		foreach ( $this->boxes( $copy ) as $index => $box ) {
			[ $width, $height ] = $shown[ $index ];

			$this->assertEqualsWithDelta( $width / 2, ( $box['left'] + $box['right'] ) / 2, 1.5, 'Page ' . ( $index + 1 ) . ' is centred.' );
			$this->assertGreaterThan( $height - 20 - 8, $box['top'], 'Page ' . ( $index + 1 ) . ' is at the foot.' );
			$this->assertLessThan( $height - 20 + 3, $box['bottom'], 'Page ' . ( $index + 1 ) . ' is inside the margin.' );
		}
	}

	/**
	 * Inside the CropBox, not the MediaBox: what is cut off is not shown.
	 */
	public function test_the_stamp_is_inside_the_crop_box(): void {
		[ , $copy ] = $this->stamp( Corpus::cropped(), new Stamp( self::LINE, Position::TopLeft, margin: 10 ) );
		$boxes      = $this->boxes( $copy );

		// The CropBox is [50 100 562 742] on a 612 x 792 page: 50 in from
		// the left, 50 down from the top.
		$this->assertEqualsWithDelta( 60, $boxes[0]['left'], 0.5 );
		$this->assertGreaterThan( 60, $boxes[0]['top'] );
		$this->assertLessThan( 70, $boxes[0]['top'] );

		// A MediaBox from (-200, -300) is still the page's corner.
		$this->assertEqualsWithDelta( 10, $boxes[1]['left'], 0.5 );
		$this->assertLessThan( 20, $boxes[1]['top'] );
	}

	/**
	 * @return array<string, array{0: Position, 1: string, 2: string}>
	 */
	public static function positions(): array {
		return array(
			'bottom left'   => array( Position::BottomLeft, 'left', 'bottom' ),
			'bottom centre' => array( Position::BottomCenter, 'centre', 'bottom' ),
			'bottom right'  => array( Position::BottomRight, 'right', 'bottom' ),
			'top left'      => array( Position::TopLeft, 'left', 'top' ),
			'top centre'    => array( Position::TopCenter, 'centre', 'top' ),
			'top right'     => array( Position::TopRight, 'right', 'top' ),
		);
	}

	#[DataProvider( 'positions' )]
	public function test_each_position( Position $position, string $across, string $down ): void {
		[ , $copy ] = $this->stamp( Corpus::plain( 1 ), new Stamp( self::LINE, $position, margin: 30 ) );
		$box        = $this->boxes( $copy )[0];

		match ( $across ) {
			'left'   => $this->assertEqualsWithDelta( 30, $box['left'], 0.5 ),
			'right'  => $this->assertEqualsWithDelta( 595 - 30, $box['right'], 1.0 ),
			'centre' => $this->assertEqualsWithDelta( 595 / 2, ( $box['left'] + $box['right'] ) / 2, 1.0 ),
		};

		if ( 'top' === $down ) {
			$this->assertGreaterThan( 30 - 3, $box['top'] );
			$this->assertLessThan( 30 + 3, $box['top'] );
		} else {
			$this->assertGreaterThan( 842 - 30 - 3, $box['bottom'] );
			$this->assertLessThan( 842 - 30 + 3, $box['bottom'] );
		}
	}

	/**
	 * A line too long for the page is set smaller, and only below the
	 * smallest size cut short -- and never runs off the page.
	 */
	public function test_a_long_line_is_made_smaller_then_shorter_and_stays_on_the_page(): void {
		$narrow = $this->narrow_page();

		[ $smaller ] = $this->stamp( $narrow, new Stamp( 'Licensed to Pat Buyer, pat@example.com', size: 12, margin: 10 ) );

		$this->assertSame( 'Licensed to Pat Buyer, pat@example.com', $smaller->text );

		$long = str_repeat( 'Very long buyer name ', 20 );

		[ $shorter, $copy ] = $this->stamp( $narrow, new Stamp( $long, size: 12, margin: 10 ) );
		$box                = $this->boxes( $copy, 'Very' )[0];

		$this->assertStringEndsWith( '...', $shorter->text );
		$this->assertLessThan( strlen( $long ), strlen( $shorter->text ) );
		$this->assertGreaterThanOrEqual( 9.5, $box['left'] );
		$this->assertLessThanOrEqual( 200 - 9.5, $box['right'] );
	}

	/**
	 * Greek, Cyrillic and Polish in an embedded subset of Noto Sans, and
	 * read back as they were written.
	 */
	public function test_a_name_helvetica_cannot_print_is_set_in_an_embedded_subset(): void {
		$line           = 'Licensed to Αλέξανδρος Παπαδόπουλος · Фёдор · Łukasz';
		[ $result, $copy ] = $this->stamp( Corpus::plain( 2 ), new Stamp( $line ) );

		$this->assertTrue( $result->exact );
		$this->assertMatchesRegularExpression( '/^[A-Z]{6}\+NotoSans-Regular$/', $result->font );

		[ , $fonts ] = Reader::run( Reader::tool( 'pdffonts' ), array(), $copy );

		$this->assertMatchesRegularExpression( '/[A-Z]{6}\+NotoSans-Regular\s+CID TrueType\s+Identity-H\s+yes\s+yes\s+yes/', $fonts );

		[ , $text ] = Reader::run( Reader::tool( 'pdftotext' ), array( '-enc', 'UTF-8' ), $copy, array( '-' ) );

		$this->assertSame( 2, substr_count( $text, $line ) );
	}

	/**
	 * A name no bundled font has loses what it must and says so, rather
	 * than stopping the copy.
	 */
	public function test_a_name_no_font_can_print_is_set_in_helvetica_as_near_as_it_goes(): void {
		[ $result, $copy ] = $this->stamp( Corpus::plain( 1 ), new Stamp( 'Licensed to 王小明 · Zoë' ) );

		$this->assertFalse( $result->exact );
		$this->assertSame( 'Helvetica', $result->font );
		$this->assertSame( 'Licensed to ??? · Zoë', $result->text );

		[ , $text ] = Reader::run( Reader::tool( 'pdftotext' ), array( '-enc', 'UTF-8' ), $copy, array( '-' ) );

		$this->assertStringContainsString( 'Licensed to ??? · Zoë', $text );
	}

	/**
	 * The page's own resource names are left alone: the stamp's take the
	 * next free number.
	 */
	public function test_names_already_on_the_page_are_not_taken_over(): void {
		[ , $copy ] = $this->stamp( Corpus::taken(), new Stamp( self::LINE ) );
		$page       = ( new PdfReader( $this->file( $copy ) ) )->pages()[0]['page'];
		$resources  = \SugarCommerce\Pdf\Reading\Serialiser::write( $page->get( 'Resources' ) );

		$this->assertStringContainsString( '/SCStampF 3 0 R', $resources );
		$this->assertStringContainsString( '/SCStampF1 3 0 R', $resources );
		$this->assertMatchesRegularExpression( '/\/SCStampF2 \d+ 0 R/', $resources );
		$this->assertStringContainsString( '/SCStampGS <</ca 0.1>>', $resources );
		$this->assertMatchesRegularExpression( '/\/SCStampGS1 \d+ 0 R/', $resources );
	}

	/**
	 * A stamped copy stamped again carries both lines.
	 */
	public function test_a_stamped_copy_can_be_stamped_again(): void {
		[ , $once ]  = $this->stamp( Corpus::plain( 2, array( 'xref' => 'stream' ) ), new Stamp( 'First line', Position::TopLeft ) );
		[ , $twice ] = $this->stamp( $once, new Stamp( 'Second line', Position::BottomRight ) );

		$this->assertStringStartsWith( $once, $twice );

		[ , $text ] = Reader::run( Reader::tool( 'pdftotext' ), array(), $twice, array( '-' ) );

		$this->assertSame( 2, substr_count( $text, 'First line' ) );
		$this->assertSame( 2, substr_count( $text, 'Second line' ) );
	}

	public function test_the_colour_and_opacity_are_written(): void {
		[ , $copy ] = $this->stamp( Corpus::plain( 1 ), new Stamp( self::LINE, color: Color::hex( '#ff0000' ), opacity: 0.5 ) );

		$this->assertStringContainsString( '<</Type /ExtGState /ca 0.5 /CA 0.5>>', $copy );
		$this->assertStringContainsString( "1.000 0.000 0.000 rg\n", $copy );
	}

	/**
	 * Sizes, margins and opacity out of range are brought into it.
	 */
	public function test_out_of_range_values_are_brought_into_range(): void {
		$stamp = new Stamp( "  Two\nlines\t ", size: 400, margin: -5, opacity: 3 );

		$this->assertSame( 'Two lines', $stamp->text );
		$this->assertSame( 72.0, $stamp->size );
		$this->assertSame( 0.0, $stamp->margin );
		$this->assertSame( 1.0, $stamp->opacity );
		$this->assertSame( Stamp::MIN_SIZE, ( new Stamp( 'x', size: 1 ) )->size );
		$this->assertSame( 0.05, ( new Stamp( 'x', opacity: 0 ) )->opacity );
	}

	/**
	 * The subject is set where nothing would contradict it, and left where
	 * the document's XMP would.
	 */
	public function test_the_subject_is_written_only_without_xmp(): void {
		[ , $plain ] = $this->stamp( Corpus::plain( 1 ), new Stamp( self::LINE, subject: 'Licensed to Zoë' ) );

		[ , $info ] = Reader::run( Reader::tool( 'pdfinfo' ), array(), $plain );

		$this->assertStringContainsString( 'Licensed to Zoë', $info );

		$archival = (string) file_get_contents( __DIR__ . '/../golden/einvoice-en16931.pdf' );

		[ , $kept ] = $this->stamp( $archival, new Stamp( self::LINE, subject: 'Licensed to Zoë' ) );

		$this->assertStringNotContainsString( '/Subject', substr( $kept, strlen( $archival ) ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusals(): array {
		$plain = Corpus::plain( 2 );

		return array(
			'encrypted, RC4, no user password' => array( (string) file_get_contents( __DIR__ . '/../stamping/encrypted-rc4.pdf' ), Unreadable::ENCRYPTED ),
			'encrypted, AES-256'               => array( (string) file_get_contents( __DIR__ . '/../stamping/encrypted-aes256.pdf' ), Unreadable::ENCRYPTED ),
			'not a PDF'                        => array( "PK\x03\x04 a zip", Unreadable::NOT_PDF ),
			'an empty file'                    => array( '', Unreadable::NOT_PDF ),
			'cut off half way'                 => array( substr( $plain, 0, intdiv( strlen( $plain ), 2 ) ), Unreadable::DAMAGED ),
			'startxref past the end'           => array( (string) preg_replace( '/startxref\n\d+/', "startxref\n99999999", $plain ), Unreadable::DAMAGED ),
			'startxref at no section'          => array( (string) preg_replace( '/startxref\n\d+/', "startxref\n12", Corpus::plain( 40 ) ), Unreadable::DAMAGED ),
			'a table that is not one'          => array( str_replace( "0000000000 65535 f\r\n", "00000000x0 65535 f\r\n", $plain ), Unreadable::DAMAGED ),
			'no catalogue'                     => array( str_replace( '/Root 1 0 R', '/Root 99 0 R', $plain ), Unreadable::DAMAGED ),
			'a page tree that loops'           => array( str_replace( '/Kids [5 0 R 7 0 R]', '/Kids [5 0 R 2 0 R]', $plain ), Unreadable::DAMAGED ),
			'a page listed twice'              => array( str_replace( '/Kids [5 0 R 7 0 R]', '/Kids [5 0 R 5 0 R]', $plain ), Unreadable::DAMAGED ),
			'no pages'                         => array( str_replace( '/Kids [5 0 R 7 0 R]', '/Kids []      ', $plain ), Unreadable::DAMAGED ),
			'an unread filter on an xref'      => array( str_replace( '/Filter /FlateDecode', '/Filter /LZWDecode  ', Corpus::plain( 1, array( 'xref' => 'stream' ) ) ), Unreadable::UNSUPPORTED ),
		);
	}

	/**
	 * Refused with the reason, and nothing left where the copy would have
	 * gone -- not even a copy that was there before: the original is what
	 * the caller hands over.
	 */
	#[DataProvider( 'refusals' )]
	public function test_what_cannot_be_stamped_for_certain_is_refused( string $original, string $reason ): void {
		$source = $this->file( $original );
		$target = $this->file( 'an old copy' );

		try {
			Stamper::stamp( $source, $target, new Stamp( self::LINE ) );
			$this->fail( 'Stamped what should have been refused.' );
		} catch ( Refused $refused ) {
			$this->assertSame( $reason, $refused->reason, $refused->getMessage() );
		}

		$this->assertFileDoesNotExist( $target );

		$this->expectException( Refused::class );
		Stamper::check( $source );
	}

	public function test_a_file_that_is_not_there_is_refused(): void {
		$this->expectExceptionObject( new Refused( Unreadable::NOT_PDF, '' ) );

		try {
			Stamper::stamp( __DIR__ . '/../stamping/missing.pdf', $this->path(), new Stamp( self::LINE ) );
		} catch ( Refused $refused ) {
			$this->assertSame( Unreadable::NOT_PDF, $refused->reason );
			throw new Refused( $refused->reason, '' );
		}
	}

	public function test_a_stream_wrapper_is_never_followed(): void {
		$this->expectException( Refused::class );

		Stamper::stamp( 'php://memory', $this->path(), new Stamp( self::LINE ) );
	}

	public function test_time_running_out_refuses_and_leaves_nothing(): void {
		$target = $this->path();

		try {
			Stamper::stamp( $this->file( Corpus::deep() ), $target, new Stamp( self::LINE ), microtime( true ) - 1 );
			$this->fail( 'Ran past its time.' );
		} catch ( Refused $refused ) {
			$this->assertSame( Unreadable::TOO_SLOW, $refused->reason );
		}

		$this->assertFileDoesNotExist( $target );
	}

	public function test_a_copy_that_cannot_be_written_is_refused(): void {
		$this->expectExceptionObject( new Refused( Refused::UNWRITABLE, '' ) );

		try {
			Stamper::stamp( $this->file( Corpus::plain( 1 ) ), __DIR__ . '/../.tmp/no/such/folder/copy.pdf', new Stamp( self::LINE ) );
		} catch ( Refused $refused ) {
			throw new Refused( $refused->reason, '' );
		}
	}

	public function test_the_original_is_never_the_target(): void {
		$source = $this->file( Corpus::plain( 1 ) );

		$this->expectException( \InvalidArgumentException::class );
		Stamper::stamp( $source, $source, new Stamp( self::LINE ) );
	}

	public function test_an_empty_line_is_not_a_stamp(): void {
		$this->expectException( \InvalidArgumentException::class );
		Stamper::stamp( $this->file( Corpus::plain( 1 ) ), $this->path(), new Stamp( " \n\t " ) );
	}

	/**
	 * A copy of the large golden document is the original and a few
	 * kilobytes: one drawing for every page of the same size.
	 */
	public function test_pages_of_one_size_share_one_drawing(): void {
		$original           = (string) file_get_contents( __DIR__ . '/../golden/long.pdf' );
		[ $result, $copy ] = $this->stamp( $original, new Stamp( self::LINE ) );

		$this->assertGreaterThan( 1, $result->pages );
		$this->assertSame( 1, substr_count( substr( $copy, strlen( $original ) ), ' Tj' ) );
		$this->assertLessThan( 6000, strlen( $copy ) - strlen( $original ) );
	}

	/**
	 * The words of a page's text, sorted, less one copy of a line's.
	 *
	 * @param string $text  Extracted text.
	 * @param string $minus A line whose words to take away.
	 *
	 * @return list<string>
	 */
	private static function words( string $text, string $minus = '' ): array {
		$words = preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );

		foreach ( preg_split( '/\s+/u', $minus, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$at = array_search( $word, $words, true );

			if ( false !== $at ) {
				unset( $words[ $at ] );
			}
		}

		sort( $words, SORT_STRING );

		return array_values( $words );
	}

	/**
	 * Stamp bytes, and return what came back and the copy.
	 *
	 * @param string $original The PDF.
	 * @param Stamp  $stamp    The stamp.
	 *
	 * @return array{0: Result, 1: string}
	 */
	private function stamp( string $original, Stamp $stamp ): array {
		$target = $this->path();
		$result = Stamper::stamp( $this->file( $original ), $target, $stamp );

		return array( $result, (string) file_get_contents( $target ) );
	}

	/**
	 * A one-page PDF 200 points wide.
	 *
	 * @return string
	 */
	private function narrow_page(): string {
		return Corpus::build(
			array(
				1 => '<< /Type /Catalog /Pages 2 0 R >>',
				2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
				3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 300] >>',
			)
		);
	}

	/**
	 * Where the stamp is on each page, as poppler finds its words: the
	 * page as shown, top-left origin.
	 *
	 * @param string $copy  A stamped PDF.
	 * @param string $first The stamp's first word.
	 *
	 * @return list<array{left: float, right: float, top: float, bottom: float}>
	 */
	private function boxes( string $copy, string $first = 'Licensed' ): array {
		[ , $xml ] = Reader::run( Reader::tool( 'pdftotext' ), array( '-bbox' ), $copy, array( '-' ) );
		$boxes     = array();

		foreach ( array_slice( explode( '<page ', $xml ), 1 ) as $page ) {
			preg_match_all( '/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">([^<]*)<\/word>/', $page, $words, PREG_SET_ORDER );

			$line = array();

			foreach ( $words as $word ) {
				if ( $word[5] === $first ) {
					$line = array();
				}

				if ( array() !== $line || $word[5] === $first ) {
					$line[] = $word;
				}
			}

			$this->assertNotSame( array(), $line, 'The stamp is on the page.' );

			$boxes[] = array(
				'left'   => (float) $line[0][1],
				'right'  => (float) max( array_column( $line, 3 ) ),
				'top'    => (float) min( array_column( $line, 2 ) ),
				'bottom' => (float) max( array_column( $line, 4 ) ),
			);
		}

		return $boxes;
	}

	/**
	 * Bytes in a file of their own.
	 *
	 * @param string $bytes What to write.
	 *
	 * @return string The path.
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

		return $this->made[] = $folder . '/' . bin2hex( random_bytes( 8 ) ) . '.pdf';
	}
}
