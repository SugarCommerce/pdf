<?php
/**
 * Undoing the filters on a stream.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

/**
 * Only what the streams a reader has to open are written with: the
 * cross-reference streams and object streams of PDF 1.5, which are
 * Flate-compressed, nearly always with a PNG predictor on the first. A
 * page's drawing is never decoded here -- it is carried across as it is.
 *
 * Inflated a piece at a time and stopped at a limit, so a stream built to
 * inflate to gigabytes costs nothing.
 *
 * @internal Used by {@see Reader}.
 *
 * @since 1.6.0
 */
final class Filters {

	/**
	 * Undo a stream's filters.
	 *
	 * @since 1.6.0
	 *
	 * @param string $data    The stream's bytes.
	 * @param mixed  $filters Its `/Filter`: a Name, a list of them, or null.
	 * @param mixed  $params  Its `/DecodeParms`: a Dictionary, a list, or null.
	 * @param int    $limit   The most bytes it may decode to.
	 *
	 * @return string
	 *
	 * @throws Unreadable When a filter is not one this reads, the data is
	 *                    damaged, or it decodes past the limit.
	 */
	public static function decode( string $data, mixed $filters, mixed $params, int $limit ): string {
		$filters = is_array( $filters ) ? $filters : ( null === $filters ? array() : array( $filters ) );
		$params  = is_array( $params ) ? $params : array( $params );

		foreach ( array_values( $filters ) as $index => $filter ) {
			$name  = $filter instanceof Name ? $filter->value : '';
			$param = $params[ $index ] ?? null;

			$data = match ( $name ) {
				'FlateDecode', 'Fl'       => self::predicted( self::inflate( $data, $limit ), $param instanceof Dictionary ? $param : new Dictionary() ),
				'ASCIIHexDecode', 'AHx'   => self::hex( $data ),
				default                   => throw new Unreadable( Unreadable::UNSUPPORTED, 'A stream this has to read is encoded with ' . ( '' === $name ? 'a filter that is not a name' : '/' . $name ) . ', which is not read.' ),
			};
		}

		if ( strlen( $data ) > $limit ) {
			throw new Unreadable( Unreadable::TOO_LARGE, 'A stream decodes to more than ' . $limit . ' bytes.' );
		}

		return $data;
	}

	/**
	 * Inflate zlib data, a piece at a time, up to a limit.
	 *
	 * A stream with a damaged end -- a missing checksum, a truncated last
	 * block -- keeps what inflated before the damage, as every viewer
	 * does.
	 *
	 * @param string $data  Compressed bytes.
	 * @param int    $limit The most it may inflate to.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function inflate( string $data, int $limit ): string {
		// zlib with its header, or a bare deflate stream from a writer that
		// left the header off.
		$encoding = strlen( $data ) >= 2 && 0 === ( ( ord( $data[0] ) << 8 ) | ord( $data[1] ) ) % 31 && 8 === ( ord( $data[0] ) & 0x0F )
			? ZLIB_ENCODING_DEFLATE
			: ZLIB_ENCODING_RAW;
		$context  = inflate_init( $encoding );
		$out      = '';

		if ( false === $context ) {
			throw new Unreadable( Unreadable::DAMAGED, 'Could not start inflating a stream.' );
		}

		foreach ( str_split( $data, 8192 ) as $piece ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A damaged stream is answered below, by what came out before it.
			$inflated = @inflate_add( $context, $piece, ZLIB_SYNC_FLUSH );

			if ( false === $inflated ) {
				break;
			}

			$out .= $inflated;

			if ( strlen( $out ) > $limit ) {
				throw new Unreadable( Unreadable::TOO_LARGE, 'A stream inflates to more than ' . $limit . ' bytes.' );
			}

			if ( ZLIB_STREAM_END === inflate_get_status( $context ) ) {
				break;
			}
		}

		if ( '' === $out && '' !== $data ) {
			throw new Unreadable( Unreadable::DAMAGED, 'A compressed stream could not be inflated.' );
		}

		return $out;
	}

	/**
	 * Undo a PNG or TIFF predictor.
	 *
	 * @param string     $data   Inflated bytes.
	 * @param Dictionary $params `/DecodeParms`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function predicted( string $data, Dictionary $params ): string {
		$predictor = $params->integer( 'Predictor' ) ?? 1;

		if ( $predictor <= 1 ) {
			return $data;
		}

		$colours = max( 1, min( 32, $params->integer( 'Colors' ) ?? 1 ) );
		$bits    = $params->integer( 'BitsPerComponent' ) ?? 8;
		$columns = max( 1, min( 1 << 20, $params->integer( 'Columns' ) ?? 1 ) );

		if ( ! in_array( $bits, array( 1, 2, 4, 8, 16 ), true ) ) {
			throw new Unreadable( Unreadable::UNSUPPORTED, 'A predictor with ' . $bits . ' bits a component is not read.' );
		}

		$pixel = max( 1, intdiv( $colours * $bits + 7, 8 ) );
		$row   = intdiv( $columns * $colours * $bits + 7, 8 );

		if ( 2 === $predictor ) {
			if ( 8 !== $bits ) {
				throw new Unreadable( Unreadable::UNSUPPORTED, 'A TIFF predictor on ' . $bits . '-bit data is not read.' );
			}

			$out = '';

			foreach ( str_split( $data, $row ) as $line ) {
				for ( $index = $pixel, $length = strlen( $line ); $index < $length; $index++ ) {
					$line[ $index ] = chr( ( ord( $line[ $index ] ) + ord( $line[ $index - $pixel ] ) ) & 0xFF );
				}

				$out .= $line;
			}

			return $out;
		}

		return self::png( $data, $row, $pixel );
	}

	/**
	 * Undo the PNG filters, a row at a time, each row led by its filter byte.
	 *
	 * @param string $data  Inflated bytes.
	 * @param int    $row   Bytes in a row, without its filter byte.
	 * @param int    $pixel Bytes in a pixel.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function png( string $data, int $row, int $pixel ): string {
		// No row is longer than all there is, whatever the file says.
		$row      = min( $row, strlen( $data ) );
		$out      = '';
		$previous = str_repeat( "\0", $row );

		foreach ( str_split( $data, $row + 1 ) as $line ) {
			if ( strlen( $line ) < 2 ) {
				break;
			}

			$type = ord( $line[0] );
			$line = str_pad( substr( $line, 1 ), $row, "\0" );

			for ( $index = 0; $index < $row; $index++ ) {
				$left  = $index >= $pixel ? ord( $line[ $index - $pixel ] ) : 0;
				$up    = ord( $previous[ $index ] );
				$upper = $index >= $pixel ? ord( $previous[ $index - $pixel ] ) : 0;
				$byte  = ord( $line[ $index ] );

				$byte = match ( $type ) {
					0       => $byte,
					1       => $byte + $left,
					2       => $byte + $up,
					3       => $byte + intdiv( $left + $up, 2 ),
					4       => $byte + self::paeth( $left, $up, $upper ),
					default => throw new Unreadable( Unreadable::DAMAGED, 'A PNG predictor row has filter type ' . $type . '.' ),
				};

				$line[ $index ] = chr( $byte & 0xFF );
			}

			$out     .= $line;
			$previous = $line;
		}

		return $out;
	}

	/**
	 * The Paeth predictor.
	 *
	 * @param int $left  The byte to the left.
	 * @param int $up    The byte above.
	 * @param int $upper The byte above and to the left.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private static function paeth( int $left, int $up, int $upper ): int {
		$estimate = $left + $up - $upper;
		$to_left  = abs( $estimate - $left );
		$to_up    = abs( $estimate - $up );
		$to_upper = abs( $estimate - $upper );

		if ( $to_left <= $to_up && $to_left <= $to_upper ) {
			return $left;
		}

		return $to_up <= $to_upper ? $up : $upper;
	}

	/**
	 * Undo ASCIIHexDecode.
	 *
	 * @param string $data Hex digits, perhaps spaced, ending `>`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function hex( string $data ): string {
		$digits = (string) preg_replace( '/[^0-9A-Fa-f]/', '', strstr( $data, '>', true ) ?: $data );

		if ( 1 === strlen( $digits ) % 2 ) {
			$digits .= '0';
		}

		return (string) hex2bin( $digits );
	}
}
