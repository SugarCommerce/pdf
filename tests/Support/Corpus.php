<?php
/**
 * PDFs built by hand, for the stamper to read.
 *
 * Each is made the way some other writer makes them -- a classic table,
 * a cross-reference stream with its objects packed into object streams,
 * a hybrid, a file updated twice, a page tree whose pages inherit their
 * resources and turn, offsets a few bytes out -- so the reader is tested
 * against the shapes of real files and not only the ones this library
 * writes. Every page says "Page N" in Helvetica, for a text extractor to
 * find beside the stamp.
 *
 * @package SugarCommerce\Pdf
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Tests\Support;

/**
 * Class Corpus
 */
final class Corpus {

	/**
	 * A page's drawing: its number, and a frame round the page's box.
	 *
	 * @param int    $number The page's number.
	 * @param string $font   The font's name in its resources.
	 *
	 * @return string
	 */
	public static function drawing( int $number, string $font = 'F1' ): string {
		return "BT /{$font} 14 Tf 72 700 Td (Page {$number}) Tj ET";
	}

	/**
	 * A stream object's body.
	 *
	 * @param string $data       Its bytes.
	 * @param string $dictionary More entries.
	 * @param bool   $deflate    Whether to compress it.
	 *
	 * @return string
	 */
	public static function stream( string $data, string $dictionary = '', bool $deflate = false ): string {
		if ( $deflate ) {
			$data        = (string) gzcompress( $data );
			$dictionary .= ' /Filter /FlateDecode';
		}

		return '<< /Length ' . strlen( $data ) . ' ' . $dictionary . " >>\nstream\n" . $data . "\nendstream";
	}

	/**
	 * A whole file.
	 *
	 * @param array<int, string> $objects Number => body.
	 * @param array<string, mixed> $options `xref`: table (default), stream or
	 *                                      hybrid; `packed`: numbers to put in
	 *                                      an object stream (stream, hybrid);
	 *                                      `trailer`: more trailer entries;
	 *                                      `shift`: bytes to add to every
	 *                                      offset in the table, to make it
	 *                                      wrong; `junk`: bytes after %%EOF.
	 *
	 * @return string
	 */
	public static function build( array $objects, array $options = array() ): string {
		$mode    = $options['xref'] ?? 'table';
		$packed  = 'table' === $mode ? array() : ( $options['packed'] ?? array() );
		$trailer = $options['trailer'] ?? '/Root 1 0 R';
		$shift   = $options['shift'] ?? 0;
		$out     = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$where   = array();
		$size    = max( array_keys( $objects ) ) + 1;

		ksort( $objects );

		foreach ( $objects as $number => $body ) {
			if ( in_array( $number, $packed, true ) ) {
				continue;
			}

			$where[ $number ] = strlen( $out );
			$out             .= "{$number} 0 obj\n{$body}\nendobj\n";
		}

		$inside = array();

		if ( array() !== $packed ) {
			$container = $size++;
			$head      = '';
			$data      = '';

			foreach ( $packed as $index => $number ) {
				$inside[ $number ] = array( $container, $index );
				$head             .= $number . ' ' . strlen( $data ) . ' ';
				$data             .= $objects[ $number ] . "\n";
			}

			$where[ $container ] = strlen( $out );
			$out                .= "{$container} 0 obj\n" . self::stream( $head . $data, '/Type /ObjStm /N ' . count( $packed ) . ' /First ' . strlen( $head ), true ) . "\nendobj\n";
		}

		if ( 'table' === $mode ) {
			$start = strlen( $out );
			$out  .= self::table( $where, $size, $shift ) . "trailer\n<< /Size {$size} {$trailer} >>\nstartxref\n{$start}\n%%EOF\n";
		} elseif ( 'stream' === $mode ) {
			$start = strlen( $out );
			$out  .= self::xref_stream( $size, $where + array( $size => $start ), $inside, $size + 1, $trailer );
		} else {
			// A hybrid: the table lists what is in the file, a stream beside
			// it what is packed, for readers that know streams.
			$beside = strlen( $out );
			$out   .= self::xref_stream( $size, array( $size => $beside ), $inside, $size + 1, '' );
			$start  = strlen( $out );
			$size  += 1;
			$out   .= self::table( $where, $size, $shift, array_keys( $inside ) ) . "trailer\n<< /Size {$size} {$trailer} /XRefStm {$beside} >>\nstartxref\n{$start}\n%%EOF\n";
		}

		return $out . ( $options['junk'] ?? '' );
	}

	/**
	 * An incremental update appended to a file.
	 *
	 * @param string             $pdf     The file.
	 * @param array<int, string> $objects Number => body: new, or a new version.
	 * @param array<string, mixed> $options `xref`: table or stream; `trailer`;
	 *                                      `free`: numbers to mark free.
	 *
	 * @return string
	 */
	public static function update( string $pdf, array $objects, array $options = array() ): string {
		preg_match_all( '/startxref\s+(\d+)/', $pdf, $found );

		$prev    = (int) end( $found[1] );
		$trailer = ( $options['trailer'] ?? '/Root 1 0 R' ) . ' /Prev ' . $prev;
		preg_match_all( '/\/Size (\d+)/', $pdf, $sizes );
		$size  = max( max( array_map( 'intval', $sizes[1] ) ), max( array_keys( $objects ) ) + 1 );
		$out   = $pdf;
		$where = array();

		foreach ( $objects as $number => $body ) {
			$where[ $number ] = strlen( $out );
			$out             .= "{$number} 0 obj\n{$body}\nendobj\n";
		}

		$start = strlen( $out );

		if ( 'stream' === ( $options['xref'] ?? 'table' ) ) {
			return $out . self::xref_stream( $size, $where + array( $size => $start ), array(), $size + 1, $trailer, $options['free'] ?? array() );
		}

		$table = "xref\n";

		foreach ( $options['free'] ?? array() as $number ) {
			$table .= "{$number} 1\n0000000000 00001 f\r\n";
		}

		foreach ( $where as $number => $offset ) {
			$table .= "{$number} 1\n" . sprintf( "%010d 00000 n\r\n", $offset );
		}

		return $out . $table . "trailer\n<< /Size {$size} {$trailer} >>\nstartxref\n{$start}\n%%EOF\n";
	}

	/**
	 * A classic table of every object from 0.
	 *
	 * @param array<int, int> $where Number => offset.
	 * @param int             $size  One past the highest number.
	 * @param int             $shift Added to every offset.
	 * @param list<int>       $leave Numbers left out of the table: a
	 *                               hybrid's packed objects, which only
	 *                               its stream lists.
	 *
	 * @return string
	 */
	private static function table( array $where, int $size, int $shift, array $leave = array() ): string {
		$runs = array();

		for ( $number = 0; $number < $size; $number++ ) {
			if ( in_array( $number, $leave, true ) ) {
				continue;
			}

			$line = 0 === $number ? "0000000000 65535 f\r\n" : ( isset( $where[ $number ] )
				? sprintf( "%010d 00000 n\r\n", $where[ $number ] + $shift )
				: "0000000000 00001 f\r\n" );
			$last = array_key_last( $runs );

			if ( null !== $last && $runs[ $last ][0] + count( $runs[ $last ][1] ) === $number ) {
				$runs[ $last ][1][] = $line;
			} else {
				$runs[] = array( $number, array( $line ) );
			}
		}

		$table = "xref\n";

		foreach ( $runs as [ $first, $lines ] ) {
			$table .= $first . ' ' . count( $lines ) . "\n" . implode( '', $lines );
		}

		return $table;
	}

	/**
	 * A cross-reference stream object, PNG-predicted and compressed as
	 * most writers make them.
	 *
	 * @param int                             $number  Its own number.
	 * @param array<int, int>                 $where   Number => offset, its own included.
	 * @param array<int, array{0: int, 1: int}> $inside Number => object stream and index.
	 * @param int                             $size    One past the highest number.
	 * @param string                          $trailer Trailer entries.
	 * @param list<int>                       $free    Numbers to mark free.
	 *
	 * @return string
	 */
	private static function xref_stream( int $number, array $where, array $inside, int $size, string $trailer, array $free = array() ): string {
		$rows = array();

		foreach ( $where as $object => $offset ) {
			$rows[ $object ] = "\x01" . pack( 'N', $offset ) . "\x00\x00";
		}

		foreach ( $inside as $object => [ $container, $index ] ) {
			$rows[ $object ] = "\x02" . pack( 'N', $container ) . pack( 'n', $index );
		}

		foreach ( $free as $object ) {
			$rows[ $object ] = "\x00" . pack( 'N', 0 ) . "\x00\x01";
		}

		ksort( $rows );

		$index    = array();
		$data     = '';
		$previous = str_repeat( "\0", 7 );

		foreach ( $rows as $object => $row ) {
			$last = array_key_last( $index );

			if ( null !== $last && $last % 2 === 1 && $index[ $last - 1 ] + $index[ $last ] === $object ) {
				++$index[ $last ];
			} else {
				$index[] = $object;
				$index[] = 1;
			}

			// PNG "Up": each byte less the one above it.
			$data .= "\x02";

			for ( $byte = 0; $byte < 7; $byte++ ) {
				$data .= chr( ( ord( $row[ $byte ] ) - ord( $previous[ $byte ] ) ) & 0xFF );
			}

			$previous = $row;
		}

		$dictionary = '/Type /XRef /Size ' . $size . ' /W [1 4 2] /Index [' . implode( ' ', $index ) . '] /DecodeParms << /Predictor 12 /Columns 7 >> ' . $trailer;

		return "{$number} 0 obj\n" . self::stream( $data, $dictionary, true ) . "\nendobj\nstartxref\n" . $where[ $number ] . "\n%%EOF\n";
	}

	/**
	 * Every shape, by name.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'classic table'                   => self::plain( 3 ),
			'xref stream and object streams'  => self::plain( 4, array( 'xref' => 'stream' ) ),
			'hybrid'                          => self::plain( 2, array( 'xref' => 'hybrid' ) ),
			'updated twice'                   => self::updated(),
			'updated with a stream'           => self::updated( 'stream' ),
			'inherited resources and turns'   => self::inherited(),
			'contents of every shape'         => self::contents(),
			'crop box off the origin'         => self::cropped(),
			'names already taken'             => self::taken(),
			'offsets a few bytes out'         => self::plain( 2, array( 'shift' => 3 ) ),
			'junk after the end'              => self::plain( 2, array( 'junk' => str_repeat( "\0", 300 ) ) ),
			'startxref a few bytes out'       => (string) preg_replace_callback( '/startxref\n(\d+)/', static fn( array $found ): string => "startxref\n" . ( (int) $found[1] - 6 ), self::plain( 2 ) ),
			'deep page tree'                  => self::deep(),
			'many object streams'             => self::spread( 24 ),
		);
	}

	/**
	 * A plain file of so many pages: catalogue 1, tree 2, font 3, then
	 * each page and its drawing; the font dictionary shared by reference.
	 *
	 * @param int                  $count   Pages.
	 * @param array<string, mixed> $options For build().
	 *
	 * @return string
	 */
	public static function plain( int $count, array $options = array() ): string {
		$objects = array(
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			4 => '<< /F1 3 0 R >>',
		);
		$kids    = array();

		for ( $page = 1; $page <= $count; $page++ ) {
			$number = 3 + 2 * $page;
			$kids[] = "{$number} 0 R";

			$objects[ $number ]     = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font 4 0 R /ProcSet [/PDF /Text] >> /Contents " . ( $number + 1 ) . ' 0 R >>';
			$objects[ $number + 1 ] = self::stream( self::drawing( $page ), '', 0 === $page % 2 );
		}

		$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $count . ' >>';

		if ( 'table' !== ( $options['xref'] ?? 'table' ) ) {
			// Everything but the streams packed, as a PDF 1.5 writer does.
			$options['packed'] ??= array_values( array_filter( array_keys( $objects ), static fn( int $number ): bool => ! str_contains( $objects[ $number ], 'stream' ) ) );
		}

		return self::build( $objects, $options );
	}

	/**
	 * A book of so many pages with an object stream to each, numbered from 1
	 * as qpdf numbers them: more of them than are kept open at once. Each
	 * holds a page and the fonts that page is set in.
	 *
	 * @param int $count Pages.
	 *
	 * @return string
	 */
	public static function spread( int $count ): string {
		$objects = array();
		$inside  = array();
		$where   = array();
		$kids    = array();
		$next    = $count + 1;
		$tree    = $next++;
		$root    = $next++;
		$font    = $next++;

		for ( $page = 1; $page <= $count; $page++ ) {
			$number = $next++;
			$fonts  = $next++;
			$drawn  = $next++;
			$kids[] = "{$number} 0 R";
			$body   = "<< /Type /Page /Parent {$tree} 0 R /MediaBox [0 0 595 842] /Resources << /Font {$fonts} 0 R >> /Contents {$drawn} 0 R >> ";
			$head   = "{$number} 0 {$fonts} " . strlen( $body ) . ' ';

			$inside[ $number ] = array( $page, 0 );
			$inside[ $fonts ]  = array( $page, 1 );
			$objects[ $page ]  = self::stream( $head . $body . "<< /F1 {$font} 0 R >>", '/Type /ObjStm /N 2 /First ' . strlen( $head ), true );
			$objects[ $drawn ] = self::stream( self::drawing( $page ) );
		}

		$objects[ $tree ] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $count . ' >>';
		$objects[ $root ] = "<< /Type /Catalog /Pages {$tree} 0 R >>";
		$objects[ $font ] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$out              = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";

		ksort( $objects );

		foreach ( $objects as $number => $body ) {
			$where[ $number ] = strlen( $out );
			$out             .= "{$number} 0 obj\n{$body}\nendobj\n";
		}

		return $out . self::xref_stream( $next, $where + array( $next => strlen( $out ) ), $inside, $next + 1, "/Root {$root} 0 R" );
	}

	/**
	 * One page whose own object, 5, is the first in an object stream, 4.
	 *
	 * @param string $stream The object stream.
	 *
	 * @return string
	 */
	public static function packed( string $stream ): string {
		$out   = "%PDF-1.5\n";
		$where = array();

		foreach ( array( 1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '<< /Type /Pages /Kids [5 0 R] /Count 1 >>', 4 => $stream ) as $number => $body ) {
			$where[ $number ] = strlen( $out );
			$out             .= "{$number} 0 obj\n{$body}\nendobj\n";
		}

		return $out . self::xref_stream( 6, $where + array( 6 => strlen( $out ) ), array( 5 => array( 4, 0 ) ), 7, '/Root 1 0 R' );
	}

	/**
	 * Pages in an object stream each, most of it white space.
	 *
	 * @param int $count Pages.
	 * @param int $size  How many bytes each stream inflates to.
	 *
	 * @return string
	 */
	public static function swollen( int $count, int $size ): string {
		$out    = "%PDF-1.5\n";
		$where  = array();
		$inside = array();
		$kids   = array();

		for ( $page = 1; $page <= $count; $page++ ) {
			$number            = $count + $page;
			$kids[]            = "{$number} 0 R";
			$inside[ $number ] = array( $page, 0 );
			$where[ $page ]    = strlen( $out );
			$out              .= "{$page} 0 obj\n" . self::stream( str_pad( "{$number} 0 << /Type /Page /MediaBox [0 0 9 9] >>", $size ), '/Type /ObjStm /N 1 /First ' . strlen( "{$number} 0 " ), true ) . "\nendobj\n";
		}

		$next           = 2 * $count + 1;
		$where[ $next ] = strlen( $out );
		$out           .= "{$next} 0 obj\n<< /Type /Pages /Kids [" . implode( ' ', $kids ) . "] /Count {$count} >>\nendobj\n";
		$root           = $next + 1;
		$where[ $root ] = strlen( $out );
		$out           .= "{$root} 0 obj\n<< /Type /Catalog /Pages {$next} 0 R >>\nendobj\n";

		return $out . self::xref_stream( $root + 1, $where + array( $root + 1 => strlen( $out ) ), $inside, $root + 2, "/Root {$root} 0 R" );
	}

	/**
	 * Three pages, then an update that changes page 1's drawing and adds a
	 * fourth page, then one that removes page 2.
	 *
	 * @param string $xref How the updates are written.
	 *
	 * @return string
	 */
	public static function updated( string $xref = 'table' ): string {
		$pdf = self::plain( 3, array( 'xref' => $xref ) );

		$pdf = self::update(
			$pdf,
			array(
				6  => self::stream( self::drawing( 1 ) . ' BT /F1 9 Tf 72 680 Td (revised) Tj ET' ),
				20 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font 4 0 R >> /Contents 21 0 R >>',
				21 => self::stream( self::drawing( 4 ) ),
				2  => '<< /Type /Pages /Kids [5 0 R 7 0 R 9 0 R 20 0 R] /Count 4 >>',
			),
			array( 'xref' => $xref )
		);

		return self::update(
			$pdf,
			array( 2 => '<< /Type /Pages /Kids [5 0 R 9 0 R 20 0 R] /Count 3 >>' ),
			array(
				'xref' => $xref,
				'free' => array( 7, 8 ),
			)
		);
	}

	/**
	 * Pages that inherit their resources, MediaBox and turn from the tree:
	 * a portrait page, a landscape one, and pages turned 90, 180 and 270.
	 *
	 * @return string
	 */
	public static function inherited(): string {
		$objects = array(
			1  => '<< /Type /Catalog /Pages 2 0 R >>',
			2  => '<< /Type /Pages /Kids [10 0 R 3 0 R] /Count 5 /Resources << /Font << /F1 4 0 R >> >> /MediaBox [0 0 595 842] >>',
			3  => '<< /Type /Pages /Parent 2 0 R /Kids [11 0 R 12 0 R 13 0 R 14 0 R] /Count 4 /Rotate 90 >>',
			4  => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
			10 => '<< /Type /Page /Parent 2 0 R /Contents 20 0 R >>',
			11 => '<< /Type /Page /Parent 3 0 R /Contents 21 0 R /MediaBox [0 0 842 595] /Rotate 0 >>',
			12 => '<< /Type /Page /Parent 3 0 R /Contents 22 0 R >>',
			13 => '<< /Type /Page /Parent 3 0 R /Contents 23 0 R /Rotate 180 >>',
			14 => '<< /Type /Page /Parent 3 0 R /Contents 24 0 R /Rotate -90 >>',
		);

		foreach ( array( 20, 21, 22, 23, 24 ) as $index => $number ) {
			$objects[ $number ] = self::stream( self::drawing( $index + 1 ) );
		}

		return self::build( $objects );
	}

	/**
	 * `/Contents` as an array, as a reference to an array, missing, and
	 * one stream that leaves the state scaled and filled red.
	 *
	 * @return string
	 */
	public static function contents(): string {
		$resources = '/Resources << /Font << /F1 3 0 R >> >> /MediaBox [0 0 612 792]';

		return self::build(
			array(
				1  => '<< /Type /Catalog /Pages 2 0 R >>',
				2  => '<< /Type /Pages /Kids [4 0 R 5 0 R 6 0 R 7 0 R] /Count 4 >>',
				3  => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
				4  => "<< /Type /Page /Parent 2 0 R {$resources} /Contents [10 0 R 11 0 R] >>",
				5  => "<< /Type /Page /Parent 2 0 R {$resources} /Contents 12 0 R >>",
				6  => "<< /Type /Page /Parent 2 0 R {$resources} >>",
				7  => "<< /Type /Page /Parent 2 0 R {$resources} /Contents 14 0 R >>",
				10 => self::stream( 'BT /F1 14 Tf 72 700 Td (Page' ),
				11 => self::stream( ' 1) Tj ET' ),
				12 => '[13 0 R]',
				13 => self::stream( self::drawing( 2 ) ),
				14 => self::stream( '1 0 0 RG 1 0 0 rg 3 0 0 3 0 0 cm ' . self::drawing( 4 ) ),
			)
		);
	}

	/**
	 * A page whose CropBox is inside its MediaBox, off the origin, and one
	 * whose MediaBox does not start at zero.
	 *
	 * @return string
	 */
	public static function cropped(): string {
		return self::build(
			array(
				1 => '<< /Type /Catalog /Pages 2 0 R >>',
				2 => '<< /Type /Pages /Kids [4 0 R 5 0 R] /Count 2 /Resources << /Font << /F1 3 0 R >> >> >>',
				3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
				4 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /CropBox [50 100 562 742] /Contents 6 0 R >>',
				5 => '<< /Type /Page /Parent 2 0 R /MediaBox [-200 -300 412 492] /Contents 7 0 R >>',
				6 => self::stream( self::drawing( 1 ) ),
				7 => self::stream( '1 0 0 1 -200 -300 cm ' . self::drawing( 2 ) ),
			)
		);
	}

	/**
	 * A page whose resources already use the stamp's names.
	 *
	 * @return string
	 */
	public static function taken(): string {
		return self::build(
			array(
				1 => '<< /Type /Catalog /Pages 2 0 R >>',
				2 => '<< /Type /Pages /Kids [4 0 R] /Count 1 >>',
				3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>',
				4 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /SCStampF 3 0 R /SCStampF1 3 0 R >> /ExtGState << /SCStampGS << /ca 0.1 >> >> >> /Contents 5 0 R >>',
				5 => self::stream( self::drawing( 1, 'SCStampF' ) ),
			)
		);
	}

	/**
	 * Twelve pages four levels down.
	 *
	 * @return string
	 */
	public static function deep(): string {
		$objects = array(
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
		);
		$next    = 10;
		$page    = 0;
		$tree    = static function ( int $parent, int $depth ) use ( &$tree, &$objects, &$next, &$page ): string {
			$number = $next++;

			if ( 0 === $depth ) {
				++$page;
				$contents             = $next++;
				$objects[ $number ]   = "<< /Type /Page /Parent {$parent} 0 R /Contents {$contents} 0 R >>";
				$objects[ $contents ] = self::stream( self::drawing( $page ) );

				return "{$number} 0 R";
			}

			$kids               = array( $tree( $number, $depth - 1 ), $tree( $number, $depth - 1 ) );
			$count              = 2 ** $depth;
			$objects[ $number ] = "<< /Type /Pages /Parent {$parent} 0 R /Kids [" . implode( ' ', $kids ) . "] /Count {$count} >>";

			return "{$number} 0 R";
		};

		$kids       = array( $tree( 2, 3 ), $tree( 2, 2 ) );
		$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count 12 /MediaBox [0 0 420 595] /Resources << /Font << /F1 3 0 R >> >> >>';

		return self::build( $objects );
	}
}
