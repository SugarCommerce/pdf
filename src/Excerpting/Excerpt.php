<?php
/**
 * The first pages of an existing PDF, as a PDF of their own.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.7.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Excerpting;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

use SugarCommerce\Pdf\Reading\Dictionary;
use SugarCommerce\Pdf\Reading\Name;
use SugarCommerce\Pdf\Reading\Reader;
use SugarCommerce\Pdf\Reading\Reference;
use SugarCommerce\Pdf\Reading\Serialiser;
use SugarCommerce\Pdf\Reading\Stream;
use SugarCommerce\Pdf\Reading\Text;
use SugarCommerce\Pdf\Reading\Unreadable;

/**
 * The first few pages of a PDF written into a new, small file -- a preview
 * of a book, a course or a score that never holds the rest of it.
 *
 * Unlike a stamp, which appends to the original and so carries all of it,
 * this writes a new file from nothing: a catalogue, a page tree and the
 * chosen pages, and only the objects those pages reach -- their drawing,
 * fonts, pictures and forms, copied byte for byte without being decoded.
 * What a page points at elsewhere in the document is not followed: its
 * links and notes (`/Annots`), its place in the structure tree, the
 * outline, the other pages. A reference that would reach another page or
 * the catalogue becomes null, so nothing of the rest of the book can come
 * across inside something a page does use.
 *
 * Each page keeps what it inherited from the tree above it -- resources,
 * boxes, turn -- written on it, so it is drawn as it was.
 *
 * Refuses -- {@see Refused}, with nothing left at the target -- an
 * encrypted file, and anything it cannot read for certain. The excerpt is
 * read back before it is handed over.
 *
 * ```php
 * $made = Excerpt::first( $book, $preview, 5 );
 * $made->pages; // 5, or fewer for a shorter book
 * $made->total; // the pages the book has
 * ```
 *
 * @since 1.7.0
 */
final class Excerpt {

	/**
	 * What a page carries across: what it looks like, and nothing that
	 * points elsewhere in the document.
	 *
	 * @since 1.7.0
	 */
	public const array PAGE_KEYS = array( 'MediaBox', 'CropBox', 'BleedBox', 'TrimBox', 'ArtBox', 'Rotate', 'Resources', 'Contents', 'Group', 'UserUnit' );

	/**
	 * The most objects an excerpt may copy. A page of a real book reaches
	 * a few dozen.
	 *
	 * @since 1.7.0
	 */
	public const int MAX_OBJECTS = 500000;

	/**
	 * How deep a value may nest.
	 *
	 * @since 1.7.0
	 */
	private const int MAX_DEPTH = 64;

	/**
	 * The original.
	 *
	 * @var Reader
	 */
	private Reader $reader;

	/**
	 * The chosen pages' object numbers in the original.
	 *
	 * @var array<int, true>
	 */
	private array $chosen = array();

	/**
	 * Object numbers: the original's to the excerpt's.
	 *
	 * @var array<int, int>
	 */
	private array $numbers = array();

	/**
	 * Original objects still to copy, by their number.
	 *
	 * @var list<int>
	 */
	private array $queue = array();

	/**
	 * The next free number in the excerpt.
	 *
	 * @var int
	 */
	private int $next = 3;

	/**
	 * Start with an original.
	 *
	 * @param Reader $reader The original.
	 * @since 1.0.0
	 */
	private function __construct( Reader $reader ) {
		$this->reader = $reader;
	}

	/**
	 * Write the first pages of a PDF into a file of their own.
	 *
	 * @since 1.7.0
	 *
	 * @param string $source   The original, a file on this server. Never changed.
	 * @param string $target   Where the excerpt goes; replaced if it is there.
	 * @param int    $pages    How many pages, from the first. A book with
	 *                         fewer gives all it has.
	 * @param float  $deadline When to give up, as a `microtime( true )`;
	 *                         0 for never.
	 *
	 * @return Result
	 *
	 * @throws Refused                   When the original cannot be read for
	 *                                   certain, or the excerpt cannot be written.
	 * @throws \InvalidArgumentException When fewer than one page is asked
	 *                                   for, or the target is the source.
	 */
	public static function first( string $source, string $target, int $pages, float $deadline = 0.0 ): Result {
		if ( $pages < 1 ) {
			throw new \InvalidArgumentException( 'An excerpt needs at least one page.' );
		}

		if ( $source === $target || ( file_exists( $target ) && realpath( $source ) === realpath( $target ) ) ) {
			throw new \InvalidArgumentException( 'An excerpt cannot be written over its original.' );
		}

		try {
			$reader = new Reader( $source, $deadline );
			$all    = $reader->pages();
			$take   = array_slice( $all, 0, $pages );
			$bytes  = ( new self( $reader ) )->write( $take, $target );

			self::verify( $target, count( $take ), $deadline );

			return new Result( count( $take ), count( $all ), $bytes );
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
	 * Write the excerpt.
	 *
	 * @param list<array{reference: Reference, page: Dictionary, inherited: array<string, mixed>}> $pages  The pages to take.
	 * @param string                                                                                $target Where it goes.
	 *
	 * @return int Its size.
	 *
	 * @throws Refused    When it cannot be written.
	 * @throws Unreadable When the original cannot be read for it.
	 * @since 1.0.0
	 */
	private function write( array $pages, string $target ): int {
		$objects = array();
		$kids    = array();

		// The pages first, so a page another page points at is known.
		foreach ( $pages as $entry ) {
			$this->chosen[ $entry['reference']->number ]  = true;
			$this->numbers[ $entry['reference']->number ] = $this->next++;
		}

		foreach ( $pages as $index => $entry ) {
			if ( 0 === $index % 50 ) {
				$this->reader->check_time();
			}

			$page = new Dictionary(
				array(
					'Type'   => new Name( 'Page' ),
					'Parent' => new Reference( 2 ),
				)
			);

			// What it inherited, then its own over it.
			$own = $entry['inherited'] + $entry['page']->entries;

			foreach ( self::PAGE_KEYS as $key ) {
				if ( array_key_exists( $key, $own ) && null !== $own[ $key ] ) {
					$page = $page->with( $key, $this->value( $own[ $key ], 0 ) );
				}
			}

			$number             = $this->numbers[ $entry['reference']->number ];
			$kids[]             = new Reference( $number );
			$objects[ $number ] = Serialiser::write( $page );
		}

		// Then everything they reach, each object once.
		while ( array() !== $this->queue ) {
			$old = array_shift( $this->queue );

			if ( 0 === count( $objects ) % 200 ) {
				$this->reader->check_time();
			}

			$objects[ $this->numbers[ $old ] ] = $this->body( $this->reader->object( $old ) );
		}

		$objects[1] = Serialiser::write(
			new Dictionary(
				array(
					'Type'  => new Name( 'Catalog' ),
					'Pages' => new Reference( 2 ),
				)
			)
		);
		$objects[2] = Serialiser::write(
			new Dictionary(
				array(
					'Type'  => new Name( 'Pages' ),
					'Kids'  => $kids,
					'Count' => count( $kids ),
				)
			)
		);

		ksort( $objects );

		return $this->put( $target, $objects );
	}

	/**
	 * An object's body as the excerpt writes it.
	 *
	 * @param mixed $value The object, as the original reads.
	 *
	 * @return string
	 *
	 * @throws Unreadable When a stream's bytes cannot be read.
	 * @since 1.0.0
	 */
	private function body( mixed $value ): string {
		if ( ! $value instanceof Stream ) {
			return Serialiser::write( $this->value( $value, 0 ) );
		}

		$data       = $this->reader->raw_stream( $value );
		$dictionary = $this->value( $value->dictionary, 0 );
		$dictionary = ( $dictionary instanceof Dictionary ? $dictionary : new Dictionary() )->with( 'Length', strlen( $data ) );

		return Serialiser::write( $dictionary ) . "\nstream\n" . $data . "\nendstream";
	}

	/**
	 * A value with its references turned into the excerpt's: each object
	 * it reaches queued to copy, and any that would reach another page,
	 * the page tree or the catalogue left out.
	 *
	 * @param mixed $value A value.
	 * @param int   $depth How deep this is.
	 *
	 * @return mixed
	 *
	 * @throws Unreadable When it nests too deep, reaches too many objects,
	 *                    or the original cannot be read for it.
	 * @since 1.0.0
	 */
	private function value( mixed $value, int $depth ): mixed {
		if ( $depth > self::MAX_DEPTH ) {
			throw new Unreadable( Unreadable::DAMAGED, 'A value nests deeper than ' . self::MAX_DEPTH . '.' );
		}

		if ( $value instanceof Reference ) {
			return $this->reference( $value );
		}

		if ( $value instanceof Dictionary ) {
			$entries = array();

			foreach ( $value->entries as $key => $entry ) {
				$entries[ $key ] = $this->value( $entry, $depth + 1 );
			}

			return new Dictionary( $entries );
		}

		if ( is_array( $value ) ) {
			return array_map( fn( mixed $entry ): mixed => $this->value( $entry, $depth + 1 ), $value );
		}

		// A stream is only ever an object of its own, never inside a value.
		return $value instanceof Stream ? null : $value;
	}

	/**
	 * A reference as the excerpt's.
	 *
	 * @param Reference $reference A reference in the original.
	 *
	 * @return Reference|null Null for one to leave out.
	 *
	 * @throws Unreadable When too many objects are reached, or the
	 *                    original cannot be read for it.
	 * @since 1.0.0
	 */
	private function reference( Reference $reference ): ?Reference {
		$number = $reference->number;

		if ( isset( $this->numbers[ $number ] ) ) {
			return new Reference( $this->numbers[ $number ] );
		}

		$target = $this->reader->object( $number );

		if ( null === $target || $this->elsewhere( $target ) ) {
			return null;
		}

		if ( count( $this->numbers ) >= self::MAX_OBJECTS ) {
			throw new Unreadable( Unreadable::TOO_LARGE, 'The pages reach more than ' . self::MAX_OBJECTS . ' objects.' );
		}

		$this->numbers[ $number ] = $this->next++;
		$this->queue[]            = $number;

		return new Reference( $this->numbers[ $number ] );
	}

	/**
	 * Whether an object belongs to the rest of the document: a page not
	 * taken, a node of the page tree, the catalogue, the outline.
	 *
	 * @param mixed $target The object.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function elsewhere( mixed $target ): bool {
		$dictionary = $target instanceof Stream ? $target->dictionary : $target;

		if ( ! $dictionary instanceof Dictionary ) {
			return false;
		}

		foreach ( array( 'Page', 'Pages', 'Catalog', 'Outlines', 'StructTreeRoot', 'StructElem' ) as $type ) {
			if ( $dictionary->is( 'Type', $type ) ) {
				return true;
			}
		}

		// A page that does not say it is one: contents and a parent.
		return $dictionary->has( 'Parent' ) && $dictionary->has( 'Contents' ) && ! $dictionary->has( 'Subtype' );
	}

	/**
	 * Write the file: header, objects, a table and the trailer.
	 *
	 * @param string             $target  Where it goes.
	 * @param array<int, string> $objects Number => body, in order.
	 *
	 * @return int Its size.
	 *
	 * @throws Refused When it cannot be written.
	 * @since 1.0.0
	 */
	private function put( string $target, array $objects ): int {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Written in pieces; WP_Filesystem has no such thing.
		$out = @fopen( $target, 'wb' );

		if ( false === $out ) {
			throw new Refused( Refused::UNWRITABLE, 'Could not open ' . $target . ' to write.' );
		}

		// A binary comment on line two, so a transfer treats it as binary.
		$head     = '%PDF-' . ( '' !== $this->reader->version ? $this->reader->version : '1.7' ) . "\n%\xE2\xE3\xCF\xD3\n";
		$position = self::chunk( $out, $head, $target );
		$offsets  = array();
		$pending  = '';

		foreach ( $objects as $number => $body ) {
			$offsets[ $number ] = $position + strlen( $pending );
			$pending           .= $number . " 0 obj\n" . $body . "\nendobj\n";

			if ( strlen( $pending ) > 262144 ) {
				$position += self::chunk( $out, $pending, $target );
				$pending   = '';
			}
		}

		$position += strlen( $pending );
		$size      = max( array_keys( $offsets ) ) + 1;
		$table     = "xref\n0 " . $size . "\n0000000000 65535 f\r\n";

		for ( $number = 1; $number < $size; $number++ ) {
			$table .= isset( $offsets[ $number ] ) ? sprintf( "%010d 00000 n\r\n", $offsets[ $number ] ) : "0000000000 65535 f\r\n";
		}

		$id       = new Text( '<' . bin2hex( random_bytes( 16 ) ) . '>' );
		$trailer  = new Dictionary(
			array(
				'Size' => $size,
				'Root' => new Reference( 1 ),
				'ID'   => array( $id, $id ),
			)
		);
		$pending .= $table . "trailer\n" . Serialiser::write( $trailer ) . "\nstartxref\n" . $position . "\n%%EOF\n";

		self::chunk( $out, $pending, $target );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		clearstatcache( true, $target );

		return (int) filesize( $target );
	}

	/**
	 * Write bytes, all of them.
	 *
	 * @param resource $out    The file.
	 * @param string   $bytes  What to write.
	 * @param string   $target Its path, for the message.
	 *
	 * @return int How many were written.
	 *
	 * @throws Refused When they were not.
	 * @since 1.0.0
	 */
	private static function chunk( $out, string $bytes, string $target ): int {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See fopen above.
		$written = fwrite( $out, $bytes );

		if ( strlen( $bytes ) !== $written ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			throw new Refused( Refused::UNWRITABLE, 'Could not write all of ' . $target . '; is the disk full?' );
		}

		return $written;
	}

	/**
	 * Read the excerpt back: its pages all there.
	 *
	 * @param string $target   The excerpt.
	 * @param int    $count    How many pages it should have.
	 * @param float  $deadline When to give up.
	 *
	 * @return void
	 *
	 * @throws Refused When it is not what was meant to be written.
	 * @since 1.0.0
	 */
	private static function verify( string $target, int $count, float $deadline ): void {
		try {
			$pages = ( new Reader( $target, $deadline ) )->pages();
		} catch ( Unreadable $exception ) {
			throw new Refused( Unreadable::DAMAGED, 'The excerpt did not read back: ' . $exception->getMessage(), $exception );
		}

		if ( count( $pages ) !== $count ) {
			throw new Refused( Unreadable::DAMAGED, 'The excerpt has ' . count( $pages ) . ' pages, not ' . $count . '.' );
		}
	}

	/**
	 * Remove a part-written excerpt.
	 *
	 * @param string $target The excerpt.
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
