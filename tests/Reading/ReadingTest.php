<?php
/**
 * Reading existing PDFs: the object syntax, the filters, the
 * cross-reference sections and the page tree.
 *
 * @package SugarCommerce\Pdf
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Tests\Reading;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Pdf\Reading\Dictionary;
use SugarCommerce\Pdf\Reading\Filters;
use SugarCommerce\Pdf\Reading\Name;
use SugarCommerce\Pdf\Reading\Parser;
use SugarCommerce\Pdf\Reading\Reader;
use SugarCommerce\Pdf\Reading\Reference;
use SugarCommerce\Pdf\Reading\Serialiser;
use SugarCommerce\Pdf\Reading\Text;
use SugarCommerce\Pdf\Reading\Token;
use SugarCommerce\Pdf\Reading\Unreadable;
use SugarCommerce\Pdf\Tests\Support\Corpus;

/**
 * Class ReadingTest
 */
final class ReadingTest extends TestCase {

	/** Files made in a test, removed after it. */
	private array $made = array();

	protected function tearDown(): void {
		foreach ( $this->made as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
	}

	public function test_every_kind_of_value_is_read_and_written_back_as_it_was(): void {
		$source = '<</Type /Page /Name#20Space 1 /Ref 12 0 R /Real -.5 /Plus +3 /List [1 2 0 R (a) <4142> true false null [/Nested]]'
			. ' /Literal (with (nested) brackets and \\) an escape) /Empty () /Dict <</A /B>>>>';
		$parser = new Parser( $source );
		$value  = $parser->value();

		$this->assertInstanceOf( Dictionary::class, $value );
		$this->assertTrue( $value->is( 'Type', 'Page' ) );
		$this->assertEquals( new Reference( 12, 0 ), $value->get( 'Ref' ) );
		$this->assertSame( -0.5, $value->get( 'Real' )->number() );
		$this->assertSame( 3, $value->get( 'Plus' )->integer() );
		$this->assertEquals( new Reference( 2, 0 ), $value->get( 'List' )[1] );
		$this->assertEquals( new Token( '1' ), $value->get( 'List' )[0] );
		$this->assertSame( '(with (nested) brackets and \\) an escape)', $value->get( 'Literal' )->raw );
		$this->assertSame( '<4142>', $value->get( 'List' )[3]->raw );
		$this->assertTrue( $value->has( 'Name#20Space' ) );
		$this->assertSame( strlen( $source ), $parser->position );

		$this->assertSame(
			'<</Type /Page /Name#20Space 1 /Ref 12 0 R /Real -.5 /Plus +3 /List [1 2 0 R (a) <4142> true false null [/Nested]]'
				. ' /Literal (with (nested) brackets and \\) an escape) /Empty () /Dict <</A /B>>>>',
			Serialiser::write( $value )
		);
	}

	public function test_comments_and_odd_spacing_are_stepped_over(): void {
		$value = ( new Parser( "<< % a comment\r\n/A%another\n12\x0C0\tR/B[1%x\n2]>>" ) )->value();

		$this->assertEquals( new Reference( 12, 0 ), $value->get( 'A' ) );
		$this->assertCount( 2, $value->get( 'B' ) );
	}

	public function test_two_numbers_are_not_a_reference_without_r(): void {
		$value = ( new Parser( '[1 2 3 R 4 5]' ) )->value();

		$this->assertEquals( new Token( '1' ), $value[0] );
		$this->assertEquals( new Reference( 2, 3 ), $value[1] );
		$this->assertEquals( new Token( '4' ), $value[2] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function broken(): array {
		return array(
			'an unclosed string'     => array( '(never closed' ),
			'an unclosed dictionary' => array( '<</A 1' ),
			'a key that is no name'  => array( '<<1 2>>' ),
			'a hex string of words'  => array( '<hello>' ),
			'a stray keyword'        => array( 'endobj' ),
			'nesting to the moon'    => array( str_repeat( '[', 500 ) ),
		);
	}

	#[DataProvider( 'broken' )]
	public function test_broken_syntax_is_unreadable( string $source ): void {
		$this->expectException( Unreadable::class );

		( new Parser( $source ) )->value();
	}

	public function test_bytes_that_stop_short_ask_for_more_when_there_is_more(): void {
		$this->expectException( \LengthException::class );

		( new Parser( '<</Type /Pa', false ) )->value();
	}

	/**
	 * Each of the PNG filters undone, as a cross-reference stream may use
	 * any of them on any row.
	 */
	public function test_every_png_predictor_is_undone(): void {
		$rows    = array( "\x01\x00\x10\x00\x00", "\x01\x00\x20\x00\x00", "\x02\x00\x05\x00\x03", "\x01\x01\x00\xFF\x00", "\x01\x01\x40\x00\x00" );
		$encoded = '';
		$prior   = str_repeat( "\0", 5 );

		foreach ( $rows as $index => $row ) {
			$type     = $index % 5;
			$encoded .= chr( $type ) . self::png_filter( $type, $row, $prior );
			$prior    = $row;
		}

		$params = new Dictionary(
			array(
				'Predictor' => new Token( '15' ),
				'Columns'   => new Token( '5' ),
			)
		);

		$this->assertSame( implode( '', $rows ), Filters::decode( (string) gzcompress( $encoded ), new Name( 'FlateDecode' ), $params, 1000 ) );
	}

	/**
	 * A row is as long as the file says it is, and no longer than its data:
	 * four bytes said to be one row of 8 MB are not made 8 MB.
	 */
	public function test_a_predictor_row_is_no_longer_than_its_data(): void {
		$params = new Dictionary(
			array(
				'Predictor' => new Token( '12' ),
				'Columns'   => new Token( '1048576' ),
				'Colors'    => new Token( '8' ),
			)
		);
		$read   = Filters::decode( (string) gzcompress( "\0\1\2\3" ), new Name( 'FlateDecode' ), $params, Reader::MAX_STREAM );

		$this->assertSame( 4, strlen( $read ) );
		$this->assertStringStartsWith( "\1\2\3", $read );
	}

	public function test_a_stream_that_inflates_past_the_limit_is_stopped(): void {
		$this->expectExceptionObject( new Unreadable( Unreadable::TOO_LARGE, '' ) );

		try {
			Filters::decode( (string) gzcompress( str_repeat( 'A', 2000000 ) ), new Name( 'FlateDecode' ), null, 100000 );
		} catch ( Unreadable $exception ) {
			throw new Unreadable( $exception->reason, '' );
		}
	}

	public function test_a_filter_that_is_not_read_says_so(): void {
		$this->expectExceptionObject( new Unreadable( Unreadable::UNSUPPORTED, '' ) );

		try {
			Filters::decode( 'x', array( new Name( 'DCTDecode' ) ), null, 100 );
		} catch ( Unreadable $exception ) {
			throw new Unreadable( $exception->reason, '' );
		}
	}

	public function test_hex_and_bare_deflate_are_read(): void {
		$this->assertSame( 'AB', Filters::decode( '41 42>', new Name( 'AHx' ), null, 100 ) );
		$this->assertSame( 'hello', Filters::decode( (string) gzdeflate( 'hello' ), new Name( 'FlateDecode' ), null, 100 ) );
	}

	/**
	 * The newest word on an object wins, a free entry included; a hybrid's
	 * stream counts before older sections; the trailer is the newest.
	 */
	public function test_updates_are_read_newest_first(): void {
		$reader = new Reader( $this->file( Corpus::updated() ) );
		$pages  = $reader->pages();

		$this->assertSame( 3, $reader->sections );
		$this->assertSame( array( 5, 9, 20 ), array_map( static fn( array $page ): int => $page['reference']->number, $pages ) );
		$this->assertNull( $reader->object( 7 ), 'Freed in the last update.' );
		$this->assertStringContainsString( 'revised', $reader->source->read( $reader->object( 6 )->offset, 200 ) );
	}

	public function test_packed_objects_are_read_from_their_object_stream(): void {
		$reader = new Reader( $this->file( Corpus::plain( 2, array( 'xref' => 'stream' ) ) ) );

		$this->assertTrue( $reader->xref_stream );
		$this->assertTrue( $reader->catalogue()->is( 'Type', 'Catalog' ) );
		$this->assertCount( 2, $reader->pages() );
	}

	/**
	 * Only so many object streams are kept open. One closed is opened again
	 * when it is next asked for, never mistaken for another: every page's
	 * fonts are there after every page has been read.
	 */
	public function test_every_object_is_found_however_many_streams_they_are_in(): void {
		$reader = new Reader( $this->file( Corpus::spread( 24 ) ) );
		$pages  = $reader->pages();

		$this->assertCount( 24, $pages );

		foreach ( $pages as $index => $entry ) {
			$fonts = $reader->resolve( $entry['inherited']['Resources']->get( 'Font' ) );

			$this->assertInstanceOf( Dictionary::class, $fonts, 'Page ' . ( $index + 1 ) . ' has lost its fonts.' );
			$this->assertTrue( $fonts->has( 'F1' ) );
		}
	}

	/**
	 * Small files built to take all the memory there is, each with why it is
	 * refused.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function hostile(): array {
		return array(
			'a stream whose length is inside it' => array( Corpus::packed( "<< /Type /ObjStm /N 1 /First 4 /Length 5 0 R >>\nstream\n5 0 40\nendstream" ), Unreadable::DAMAGED ),
			'an array of eight million numbers'   => array( Corpus::packed( Corpus::stream( '5 0 [' . str_repeat( '0 ', 8000000 ) . ']', '/Type /ObjStm /N 1 /First 4', true ) ), Unreadable::TOO_LARGE ),
			'fifteen streams of twenty megabytes' => array( Corpus::swollen( 15, 20000000 ), 'read' ),
		);
	}

	/**
	 * Read in a process of its own, with the memory a site has: running out
	 * of it cannot be caught, and a download would be a blank page.
	 */
	#[DataProvider( 'hostile' )]
	public function test_a_small_file_cannot_take_all_the_memory( string $pdf, string $reason ): void {
		$code = <<<'PHP'
			require $argv[1];

			try {
				( new SugarCommerce\Pdf\Reading\Reader( $argv[2] ) )->pages();
				echo 'read';
			} catch ( SugarCommerce\Pdf\Reading\Unreadable $refused ) {
				echo $refused->reason;
			}
			PHP;

		$process = proc_open(
			array( PHP_BINARY, '-d', 'memory_limit=256M', '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-r', $code, '--', __DIR__ . '/../bootstrap.php', $this->file( $pdf ) ),
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);

		$this->assertIsResource( $process );

		$said = (string) stream_get_contents( $pipes[1] );
		$died = (string) stream_get_contents( $pipes[2] );
		proc_close( $process );

		$this->assertSame( $reason, $said, substr( $died, 0, 300 ) );
	}

	/**
	 * A hybrid written as Word writes one -- its packed objects listed in
	 * the table as free -- is read through its stream.
	 */
	public function test_a_hybrid_whose_table_frees_its_packed_objects_is_read_through_its_stream(): void {
		$pdf = Corpus::plain( 2, array( 'xref' => 'hybrid' ) );

		// The table lists only what is in the file; list the rest as free.
		$pdf = (string) preg_replace_callback(
			"/\nxref\n(.*?)trailer/s",
			static function () use ( $pdf ): string {
				preg_match( '/\/Size (\d+)/', $pdf, $size );
				preg_match_all( '/^(\d+) 0 obj/m', $pdf, $found, PREG_OFFSET_CAPTURE );

				$where = array();

				foreach ( $found[1] as [ $number, $offset ] ) {
					$where[ (int) $number ] = $offset;
				}

				$table = "\nxref\n0 {$size[1]}\n";

				for ( $number = 0; $number < (int) $size[1]; $number++ ) {
					$table .= isset( $where[ $number ] ) ? sprintf( "%010d 00000 n\r\n", $where[ $number ] ) : "0000000000 65535 f\r\n";
				}

				return $table . 'trailer';
			},
			$pdf
		);

		$reader = new Reader( $this->file( $pdf ) );

		$this->assertCount( 2, $reader->pages() );
	}

	/**
	 * What a page inherits comes down the tree, and a page's own value is
	 * kept over it.
	 */
	public function test_pages_inherit_from_the_tree(): void {
		$pages = ( new Reader( $this->file( Corpus::inherited() ) ) )->pages();

		$this->assertSame( '[0 0 595 842]', Serialiser::write( $pages[0]['inherited']['MediaBox'] ) );
		$this->assertArrayNotHasKey( 'Rotate', $pages[0]['inherited'] );
		$this->assertSame( '0', $pages[1]['inherited']['Rotate']->raw );
		$this->assertSame( '[0 0 842 595]', Serialiser::write( $pages[1]['inherited']['MediaBox'] ) );
		$this->assertSame( '90', $pages[2]['inherited']['Rotate']->raw );
		$this->assertSame( '180', $pages[3]['inherited']['Rotate']->raw );
		$this->assertInstanceOf( Dictionary::class, $pages[4]['inherited']['Resources'] );
	}

	public function test_an_object_whose_offset_is_wrong_is_found_by_looking(): void {
		$reader = new Reader( $this->file( Corpus::plain( 2, array( 'shift' => 3 ) ) ) );

		$this->assertCount( 2, $reader->pages() );
		$this->assertTrue( $reader->catalogue()->is( 'Type', 'Catalog' ) );
	}

	public function test_a_number_is_written_plainly(): void {
		$this->assertSame( '0', Serialiser::number( -0.00001 ) );
		$this->assertSame( '12.5', Serialiser::number( 12.5 ) );
		$this->assertSame( '0', Serialiser::number( INF ) );
		$this->assertSame( '100000', Serialiser::number( 1e5 ) );
		$this->assertSame( '<</A [1 true null] /B (x)>>', Serialiser::write( new Dictionary( array( 'A' => array( 1, true, null ), 'B' => new Text( '(x)' ) ) ) ) );
	}

	/**
	 * A row under a PNG filter, as a writer would make it.
	 *
	 * @param int    $type  The filter.
	 * @param string $row   The row.
	 * @param string $prior The row above.
	 *
	 * @return string
	 */
	private static function png_filter( int $type, string $row, string $prior ): string {
		$out = '';

		for ( $index = 0; $index < strlen( $row ); $index++ ) {
			$left  = $index > 0 ? ord( $row[ $index - 1 ] ) : 0;
			$up    = ord( $prior[ $index ] );
			$upper = $index > 0 ? ord( $prior[ $index - 1 ] ) : 0;
			$guess = $left + $up - $upper;
			$paeth = abs( $guess - $left ) <= abs( $guess - $up ) && abs( $guess - $left ) <= abs( $guess - $upper ) ? $left : ( abs( $guess - $up ) <= abs( $guess - $upper ) ? $up : $upper );

			$out .= chr(
				( ord( $row[ $index ] ) - match ( $type ) {
					0 => 0,
					1 => $left,
					2 => $up,
					3 => intdiv( $left + $up, 2 ),
					4 => $paeth,
				} ) & 0xFF
			);
		}

		return $out;
	}

	/**
	 * Bytes in a file of their own.
	 *
	 * @param string $bytes What to write.
	 *
	 * @return string
	 */
	private function file( string $bytes ): string {
		$folder = __DIR__ . '/../.tmp';

		if ( ! is_dir( $folder ) ) {
			mkdir( $folder, 0777, true );
		}

		$path = $this->made[] = $folder . '/' . bin2hex( random_bytes( 8 ) ) . '.pdf';
		file_put_contents( $path, $bytes );

		return $path;
	}
}
