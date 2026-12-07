<?php
/**
 * A line of text on every page of an existing PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Stamping;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

use SugarCommerce\Pdf\Fonts\FontSubset;
use SugarCommerce\Pdf\Models\Font;
use SugarCommerce\Pdf\Reading\Dictionary;
use SugarCommerce\Pdf\Reading\Reader;
use SugarCommerce\Pdf\Reading\Reference;
use SugarCommerce\Pdf\Reading\Serialiser;
use SugarCommerce\Pdf\Reading\Stream;
use SugarCommerce\Pdf\Reading\Unreadable;
use SugarCommerce\Pdf\Traits\Stamper\Lettering;
use SugarCommerce\Pdf\Traits\Stamper\Placement;
use SugarCommerce\Pdf\Traits\Stamper\Update;

/**
 * Stamps a line -- who a copy was sold to -- on every page of a PDF, by an
 * incremental update (ISO 32000 §7.5.6): the original's bytes are copied
 * as they are and the change is appended after them. Each page is written
 * again with one more content stream and a font and a transparency added
 * to its resources; nothing of the original is rewritten, recompressed or
 * even decoded, so a file of any size costs the copy and a few kilobytes,
 * and whatever the original held -- forms, signatures' byte ranges,
 * bookmarks -- is still there underneath.
 *
 * Reads classic cross-reference tables and the streams and object streams
 * of PDF 1.5, hybrids, and files already updated many times; page trees
 * whose pages inherit their resources and boxes; pages whose `/Contents` is
 * one stream, an array, or none. Placed on the page as it is shown, inside
 * its CropBox, whatever its `/Rotate`.
 *
 * Refuses -- {@see Refused}, with nothing left at the target -- an
 * encrypted file, and anything it cannot read for certain. The copy is
 * read back before it is handed over, every page checked for its stamp.
 *
 * ```php
 * Stamper::stamp( $original, $copy, new Stamp( 'Licensed to Pat Buyer · Order #1234' ) );
 * ```
 *
 * @since 1.6.0
 */
final class Stamper {

	use Lettering;
	use Placement;
	use Update;

	/**
	 * The name the stamp's font is given in a page's resources, with a
	 * number after it when the page already has one of that name.
	 *
	 * @since 1.6.0
	 */
	public const string FONT_NAME = 'SCStampF';

	/**
	 * The name of its transparency, likewise.
	 *
	 * @since 1.6.0
	 */
	public const string STATE_NAME = 'SCStampGS';

	/**
	 * Stamp every page of a PDF into a copy.
	 *
	 * @since 1.6.0
	 *
	 * @param string $source   The original, a file on this server. Never changed.
	 * @param string $target   Where the copy goes; replaced if it is there.
	 * @param Stamp  $stamp    What to stamp, and how.
	 * @param float  $deadline When to give up, as a `microtime( true )`;
	 *                         0 for never.
	 *
	 * @return Result
	 *
	 * @throws Refused                   When the original cannot be stamped
	 *                                   for certain, or the copy cannot be written.
	 * @throws \InvalidArgumentException When the line is empty, or the
	 *                                   target is the source.
	 */
	public static function stamp( string $source, string $target, Stamp $stamp, float $deadline = 0.0 ): Result {
		if ( '' === $stamp->text ) {
			throw new \InvalidArgumentException( 'A stamp needs some text.' );
		}

		if ( $source === $target || ( file_exists( $target ) && realpath( $source ) === realpath( $target ) ) ) {
			throw new \InvalidArgumentException( 'A stamped copy cannot be written over its original.' );
		}

		try {
			$reader = new Reader( $source, $deadline );
			$pages  = $reader->pages();
			$first  = $reader->size();
			$result = self::write( $reader, $pages, $target, $stamp );

			self::verify( $target, count( $pages ), $first, $deadline );

			return $result;
		} catch ( Unreadable $exception ) {
			self::discard( $target );

			throw Refused::unreadable( $exception );
		} catch ( Refused $exception ) {
			self::discard( $target );

			throw $exception;
		} catch ( \InvalidArgumentException $exception ) {
			self::discard( $target );

			throw new Refused( Unreadable::DAMAGED, $exception->getMessage(), $exception );
		}
	}

	/**
	 * Whether a file can be stamped: readable, not encrypted, with pages.
	 *
	 * Reads its cross-reference sections and page tree, which is most of
	 * the work of stamping it and none of the writing.
	 *
	 * @since 1.6.0
	 *
	 * @param string $source A file on this server.
	 *
	 * @return true
	 *
	 * @throws Refused Saying why not.
	 */
	public static function check( string $source ): bool {
		try {
			( new Reader( $source ) )->pages();
		} catch ( Unreadable $exception ) {
			throw Refused::unreadable( $exception );
		}

		return true;
	}

	/**
	 * Copy the original and append the update.
	 *
	 * @param Reader                                                                                  $reader The original.
	 * @param list<array{reference: Reference, page: Dictionary, inherited: array<string, mixed>}> $pages  Its pages.
	 * @param string                                                                                  $target Where the copy goes.
	 * @param Stamp                                                                                   $stamp  What to stamp.
	 *
	 * @return Result
	 *
	 * @throws Refused When the copy cannot be written.
	 * @since 1.0.0
	 */
	private static function write( Reader $reader, array $pages, string $target, Stamp $stamp ): Result {
		$lettering = self::lettering( $stamp );
		$next      = $reader->size();
		$objects   = array();

		// The font and the transparency, once for every page.
		$font_objects = $lettering['font'] instanceof FontSubset
			? $lettering['font']->objects( $next )
			: array( $next => Font::Helvetica->dictionary() );
		$font         = new Reference( $next );
		$next        += count( $font_objects );
		$objects     += $font_objects;

		$state                     = new Reference( $next++ );
		$objects[ $state->number ] = sprintf( '<</Type /ExtGState /ca %s /CA %s>>', self::number( $stamp->opacity ), self::number( $stamp->opacity ) );

		// Saves the state before the page's own drawing, so whatever it
		// leaves behind -- a scale, a colour -- is put back before the stamp.
		$save                     = new Reference( $next++ );
		$objects[ $save->number ] = self::stream( "q\n" );

		// One stamp stream for every page of the same size, turn and names.
		$drawn = array();
		$texts = array();

		foreach ( $pages as $index => $entry ) {
			if ( 0 === $index % 100 ) {
				$reader->check_time();
			}

			$resources = self::resources( $reader, $entry['inherited']['Resources'] ?? null );
			$font_name = self::free_name( $resources['Font'], self::FONT_NAME );
			$gs_name   = self::free_name( $resources['ExtGState'], self::STATE_NAME );
			$geometry  = self::geometry( $reader, $entry['inherited'] );
			$key       = implode( ' ', array( ...$geometry['box'], $geometry['rotate'], $font_name, $gs_name ) );

			if ( ! isset( $drawn[ $key ] ) ) {
				[ $content, $texts[] ] = self::drawing( $lettering, $stamp, $geometry, $font_name, $gs_name );

				$drawn[ $key ]                     = new Reference( $next++ );
				$objects[ $drawn[ $key ]->number ] = self::stream( $content );
			}

			$page = $entry['page']
				->with( 'Resources', self::merged( $resources, $font_name, $font, $gs_name, $state ) )
				->with( 'Contents', array( $save, ...self::contents( $reader, $entry['page']->get( 'Contents' ) ), $drawn[ $key ] ) );

			$objects[ $entry['reference']->number ] = array( $entry['reference']->generation, Serialiser::write( $page ) );
		}

		$info = self::info( $reader, $stamp, $next );

		if ( null !== $info ) {
			$objects[ $info[0]->number ] = array( $info[0]->generation, $info[1] );
			$next                        = max( $next, $info[0]->number + 1 );
		}

		$bytes = self::append( $reader, $target, $objects, $next, $info[0] ?? null );

		return new Result(
			count( $pages ),
			$bytes,
			$reader->source->size,
			$lettering['name'],
			$lettering['exact'],
			(string) ( $texts[0] ?? $lettering['text'] ),
		);
	}

	/**
	 * Read the copy back: every page there, every page ending with a
	 * stamp this wrote.
	 *
	 * @param string $target   The copy.
	 * @param int    $count    How many pages the original has.
	 * @param int    $first    The first object number the update used.
	 * @param float  $deadline When to give up.
	 *
	 * @return void
	 *
	 * @throws Refused When it is not what was meant to be written.
	 * @since 1.0.0
	 */
	private static function verify( string $target, int $count, int $first, float $deadline ): void {
		try {
			$reader = new Reader( $target, $deadline );
			$pages  = $reader->pages();

			if ( count( $pages ) !== $count ) {
				throw new Refused( Unreadable::DAMAGED, 'The stamped copy has ' . count( $pages ) . ' pages, not ' . $count . '.' );
			}

			foreach ( $pages as $entry ) {
				$contents = $entry['page']->get( 'Contents' );
				$last     = is_array( $contents ) && array() !== $contents ? $contents[ array_key_last( $contents ) ] : null;

				if ( ! $last instanceof Reference || $last->number < $first || ! $reader->object( $last->number ) instanceof Stream ) {
					throw new Refused( Unreadable::DAMAGED, 'Page ' . $entry['reference']->number . ' of the stamped copy did not read back with its stamp.' );
				}
			}
		} catch ( Unreadable $exception ) {
			throw new Refused( Unreadable::DAMAGED, 'The stamped copy did not read back: ' . $exception->getMessage(), $exception );
		}
	}

	/**
	 * Remove a part-written copy.
	 *
	 * @param string $target The copy.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function discard( string $target ): void {
		if ( is_file( $target ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A file this wrote itself, on this server.
			unlink( $target );
		}
	}
}
