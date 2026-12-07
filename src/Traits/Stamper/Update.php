<?php
/**
 * Writing the incremental update.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Traits\Stamper;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

use SugarCommerce\Pdf\Reading\Dictionary;
use SugarCommerce\Pdf\Reading\Name;
use SugarCommerce\Pdf\Reading\Reader;
use SugarCommerce\Pdf\Reading\Reference;
use SugarCommerce\Pdf\Reading\Serialiser;
use SugarCommerce\Pdf\Reading\Text;
use SugarCommerce\Pdf\Stamping\Refused;
use SugarCommerce\Pdf\Stamping\Stamp;

/**
 * The original copied byte for byte, then the new and changed objects,
 * a cross-reference section for them alone -- a table after a table, a
 * stream after a stream -- and a trailer pointing back at the original's
 * newest section (§7.5.6).
 *
 * Part of {@see \SugarCommerce\Pdf\Stamping\Stamper}: only the class uses it.
 *
 * @since 1.6.0
 */
trait Update {

	/**
	 * A number as a content stream or dictionary writes it.
	 *
	 * @param float $value The number.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function figure( float $value ): string {
		return Serialiser::number( $value );
	}

	/**
	 * An uncompressed stream object's body.
	 *
	 * @param string $data Its bytes.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function stream( string $data ): string {
		return '<</Length ' . strlen( $data ) . ">>\nstream\n" . $data . "\nendstream";
	}

	/**
	 * The document information dictionary with `/Subject` set, when the
	 * stamp asks for one and the document has no XMP metadata a changed
	 * subject would disagree with.
	 *
	 * @param Reader $reader The original.
	 * @param Stamp  $stamp  The stamp.
	 * @param int    $next   The next free object number.
	 *
	 * @return array{0: Reference, 1: string}|null The object to write, or
	 *                                             null for none.
	 * @since 1.0.0
	 */
	private static function info( Reader $reader, Stamp $stamp, int $next ): ?array {
		if ( '' === $stamp->subject || $reader->catalogue()->has( 'Metadata' ) ) {
			return null;
		}

		$current = $reader->trailer->get( 'Info' );
		$info    = $reader->resolve( $current );
		$info    = ( $info instanceof Dictionary ? $info : new Dictionary() )->with( 'Subject', self::text_string( $stamp->subject ) );

		return array( $current instanceof Reference ? $current : new Reference( $next ), Serialiser::write( $info ) );
	}

	/**
	 * A text string: ASCII as it is, anything else as UTF-16BE with its
	 * byte order mark, in hex.
	 *
	 * @param string $value UTF-8.
	 *
	 * @return Text
	 * @since 1.0.0
	 */
	private static function text_string( string $value ): Text {
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $value );

		if ( 1 !== preg_match( '/[^\x20-\x7E]/', $value ) ) {
			return new Text( '(' . str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $value ) . ')' );
		}

		return new Text( '<FEFF' . strtoupper( bin2hex( (string) mb_convert_encoding( $value, 'UTF-16BE', 'UTF-8' ) ) ) . '>' );
	}

	/**
	 * Write the copy: the original, then the update.
	 *
	 * @param Reader                                 $reader  The original.
	 * @param string                                 $target  Where the copy goes.
	 * @param array<int, string|array{int, string}> $objects Number => body, or [generation, body].
	 * @param int                                    $next    The next free object number.
	 * @param Reference|null                         $info    A new or changed information dictionary.
	 *
	 * @return int The copy's size.
	 *
	 * @throws Refused When it cannot be written.
	 * @since 1.0.0
	 */
	private static function append( Reader $reader, string $target, array $objects, int $next, ?Reference $info ): int {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Written in pieces after a stream copy; WP_Filesystem has neither.
		$out = @fopen( $target, 'wb' );

		if ( false === $out ) {
			throw new Refused( Refused::UNWRITABLE, 'Could not open ' . $target . ' to write.' );
		}

		$size   = $reader->source->size;
		$copied = stream_copy_to_stream( $reader->source->handle(), $out );

		if ( $copied !== $size ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			throw new Refused( Refused::UNWRITABLE, 'Could not copy the original into ' . $target . '.' );
		}

		// An update starts on a line of its own.
		$last     = $reader->source->read( $size - 1, 1 );
		$position = $size;
		$tail     = "\n" === $last || "\r" === $last ? '' : "\n";
		$offsets  = array();

		ksort( $objects );

		foreach ( $objects as $number => $object ) {
			[ $generation, $body ] = is_array( $object ) ? $object : array( 0, $object );

			$offsets[ $number ] = array( $position + strlen( $tail ), $generation );
			$tail              .= $number . ' ' . $generation . " obj\n" . $body . "\nendobj\n";

			// Flushed as it grows: a font subset is tens of kilobytes, and a
			// thousand pages are a thousand dictionaries.
			if ( strlen( $tail ) > 262144 ) {
				$position += self::put( $out, $tail, $target );
				$tail      = '';
			}
		}

		$position += strlen( $tail );
		$trailer   = self::trailer( $reader, $info );

		$tail .= $reader->xref_stream
			? self::xref_stream( $offsets, $next, $position, $trailer )
			: self::xref_table( $offsets, $next, $position, $trailer );

		self::put( $out, $tail, $target );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		clearstatcache( true, $target );

		return (int) filesize( $target );
	}

	/**
	 * Write bytes, all of them.
	 *
	 * @param resource $out    The copy.
	 * @param string   $bytes  What to write.
	 * @param string   $target Its path, for the message.
	 *
	 * @return int How many were written.
	 *
	 * @throws Refused When they were not.
	 * @since 1.0.0
	 */
	private static function put( $out, string $bytes, string $target ): int {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See fopen above.
		$written = fwrite( $out, $bytes );

		if ( strlen( $bytes ) !== $written ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			throw new Refused( Refused::UNWRITABLE, 'Could not write all of ' . $target . '; is the disk full?' );
		}

		return $written;
	}

	/**
	 * What the update's trailer carries over and adds.
	 *
	 * @param Reader         $reader The original.
	 * @param Reference|null $info   A new or changed information dictionary.
	 *
	 * @return array<string, mixed> Name => value: Root, Info, ID, Prev.
	 * @since 1.0.0
	 */
	private static function trailer( Reader $reader, ?Reference $info ): array {
		$entries = array( 'Root' => $reader->trailer->get( 'Root' ) );
		$info  ??= $reader->trailer->get( 'Info' );

		if ( $info instanceof Reference ) {
			$entries['Info'] = $info;
		}

		// The first identifier is the document's for good; the second is
		// this version's (§14.4).
		$id = $reader->resolve( $reader->trailer->get( 'ID' ) );

		if ( is_array( $id ) && 2 === count( $id ) && $id[0] instanceof Text ) {
			$entries['ID'] = array( $id[0], new Text( '<' . md5( $id[0]->raw . microtime() . random_int( 0, PHP_INT_MAX ) ) . '>' ) );
		}

		$entries['Prev'] = $reader->startxref;

		return $entries;
	}

	/**
	 * A classic table and trailer.
	 *
	 * @param array<int, array{0: int, 1: int}> $offsets  Number => offset and generation.
	 * @param int                               $next     The object number after the last.
	 * @param int                               $position Where the table starts.
	 * @param array<string, mixed>              $trailer  The trailer's entries.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function xref_table( array $offsets, int $next, int $position, array $trailer ): string {
		$table = "xref\n";

		foreach ( self::runs( array_keys( $offsets ) ) as [ $first, $count ] ) {
			$table .= $first . ' ' . $count . "\n";

			for ( $number = $first; $number < $first + $count; $number++ ) {
				// Twenty bytes exactly, the end of line two of them.
				$table .= sprintf( "%010d %05d n\r\n", $offsets[ $number ][0], $offsets[ $number ][1] );
			}
		}

		$dictionary = new Dictionary( array( 'Size' => $next ) + $trailer );

		return $table . 'trailer' . "\n" . Serialiser::write( $dictionary ) . "\nstartxref\n" . $position . "\n%%EOF\n";
	}

	/**
	 * A cross-reference stream, for an original whose newest section is one.
	 *
	 * @param array<int, array{0: int, 1: int}> $offsets  Number => offset and generation.
	 * @param int                               $next     The object number after the last; the stream's own.
	 * @param int                               $position Where the stream object starts.
	 * @param array<string, mixed>              $trailer  The trailer's entries.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function xref_stream( array $offsets, int $next, int $position, array $trailer ): string {
		$offsets[ $next ] = array( $position, 0 );
		$width            = max( 4, (int) ceil( strlen( dechex( max( 1, $position ) ) ) / 2 ) );
		$data             = '';
		$index            = array();

		ksort( $offsets );

		foreach ( self::runs( array_keys( $offsets ) ) as [ $first, $count ] ) {
			$index[] = $first;
			$index[] = $count;

			for ( $number = $first; $number < $first + $count; $number++ ) {
				$data .= "\x01" . substr( pack( 'J', $offsets[ $number ][0] ), -$width ) . pack( 'n', $offsets[ $number ][1] );
			}
		}

		$dictionary = new Dictionary(
			array(
				'Type'   => new Name( 'XRef' ),
				'Size'   => $next + 1,
				'Index'  => $index,
				'W'      => array( 1, $width, 2 ),
				'Length' => strlen( $data ),
			) + $trailer
		);

		return $next . " 0 obj\n" . Serialiser::write( $dictionary ) . "\nstream\n" . $data . "\nendstream\nendobj\nstartxref\n" . $position . "\n%%EOF\n";
	}

	/**
	 * Object numbers as runs of consecutive numbers.
	 *
	 * @param list<int> $numbers In order.
	 *
	 * @return list<array{0: int, 1: int}> The first of each run and its length.
	 * @since 1.0.0
	 */
	private static function runs( array $numbers ): array {
		$runs = array();

		foreach ( $numbers as $number ) {
			$last = array_key_last( $runs );

			if ( null !== $last && $runs[ $last ][0] + $runs[ $last ][1] === $number ) {
				++$runs[ $last ][1];
			} else {
				$runs[] = array( $number, 1 );
			}
		}

		return $runs;
	}
}
