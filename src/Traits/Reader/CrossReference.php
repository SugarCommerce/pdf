<?php
/**
 * A PDF's cross-reference sections.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Traits\Reader;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

use SugarCommerce\Pdf\Reading\Dictionary;
use SugarCommerce\Pdf\Reading\Filters;
use SugarCommerce\Pdf\Reading\Parser;
use SugarCommerce\Pdf\Reading\Stream;
use SugarCommerce\Pdf\Reading\Token;
use SugarCommerce\Pdf\Reading\Unreadable;

/**
 * Where every object is: `startxref`, then each section from the newest
 * back along `/Prev` -- a classic table, a cross-reference stream, or a
 * table with a stream beside it (`/XRefStm`, a hybrid file). The newest
 * word on an object wins, a free entry included.
 *
 * An entry is kept as one integer, so a file of a million objects costs
 * an array of a million integers and not a million arrays: an object in
 * the file is its offset and generation, `offset << 16 | generation`; one
 * in an object stream is negative, `-(stream << 20 | index) - 1`.
 *
 * Part of {@see \SugarCommerce\Pdf\Reading\Reader}: only the class uses it.
 *
 * @since 1.6.0
 */
trait CrossReference {

	/**
	 * An object marked free.
	 *
	 * @since 1.6.0
	 */
	private const int FREE = PHP_INT_MIN;

	/**
	 * Object number => where it is.
	 *
	 * @var array<int, int>
	 */
	private array $entries = array();

	/**
	 * Objects the table just read marks free, held back until its
	 * hybrid stream has been read.
	 *
	 * @var list<int>
	 */
	private array $freed = array();

	/**
	 * The trailer: the newest section's, with what it leaves out taken
	 * from older ones.
	 *
	 * @since 1.6.0
	 *
	 * @var Dictionary
	 */
	public Dictionary $trailer;

	/**
	 * Where the newest section is: what an update's `/Prev` points at.
	 *
	 * @since 1.6.0
	 *
	 * @var int
	 */
	public int $startxref = 0;

	/**
	 * Whether the newest section is a stream, so an update should be one.
	 *
	 * @since 1.6.0
	 *
	 * @var bool
	 */
	public bool $xref_stream = false;

	/**
	 * How many sections there are: one, plus one per incremental update.
	 *
	 * @since 1.6.0
	 *
	 * @var int
	 */
	public int $sections = 0;

	/**
	 * The object number after the highest in use.
	 *
	 * @since 1.6.0
	 *
	 * @return int
	 */
	public function size(): int {
		$highest = array() === $this->entries ? 0 : max( array_keys( $this->entries ) ) + 1;

		return max( $highest, $this->trailer->integer( 'Size' ) ?? 0 );
	}

	/**
	 * Read every section.
	 *
	 * @return void
	 *
	 * @throws Unreadable When there is no `startxref`, or a section cannot be read.
	 * @since 1.0.0
	 */
	private function read_cross_reference(): void {
		$this->trailer   = new Dictionary();
		$this->startxref = $this->find_startxref();

		$offset = $this->startxref;
		$seen   = array();

		while ( null !== $offset ) {
			// A `/Prev` that points back at a section already read is a
			// loop, and the sections before it are already in.
			if ( isset( $seen[ $offset ] ) ) {
				break;
			}

			$seen[ $offset ] = true;

			$this->check_time();

			[ $trailer, $is_stream ] = $this->read_section( $offset, 0 === $this->sections );

			if ( 0 === $this->sections ) {
				$this->xref_stream = $is_stream;
			}

			++$this->sections;

			// The newest trailer's word on Root, Info, ID and the rest; an
			// older one's only for what a newer one left out.
			$entries = $this->trailer->entries;

			foreach ( $trailer->entries as $key => $value ) {
				$entries[ $key ] ??= $value;
			}

			$this->trailer = new Dictionary( $entries );

			// A hybrid file's stream: read after its table, before the
			// sections older than both. Some writers list the packed
			// objects in the table as free, for readers that know no
			// streams; the stream's word on those is the one that counts.
			$beside = $trailer->integer( 'XRefStm' );

			if ( null !== $beside && ! isset( $seen[ $beside ] ) ) {
				$seen[ $beside ] = true;
				$this->read_section( $beside, false );
			}

			foreach ( $this->freed as $number ) {
				$this->note( $number, self::FREE );
			}

			$this->freed = array();

			$prev   = $trailer->integer( 'Prev' );
			$offset = null !== $prev && $prev >= 0 ? $prev : null;
		}

		// Anything looked up while the sections were still being read --
		// a stream's indirect /Length -- may have been looked up before
		// the section that has it, and cached as missing.
		$this->cache          = array();
		$this->object_streams = array();
	}

	/**
	 * Where the newest section is, from `startxref` near the end.
	 *
	 * @return int
	 *
	 * @throws Unreadable When it is not there.
	 * @since 1.0.0
	 */
	private function find_startxref(): int {
		$size = $this->source->size;

		// Most files end with it in their last forty bytes; some carry
		// junk after %%EOF, so up to 64 KB is looked through.
		foreach ( array( 1024, 65536 ) as $span ) {
			$from = max( 0, $size - $span );
			$tail = $this->source->read( $from, $span );
			$at   = strrpos( $tail, 'startxref' );

			if ( false !== $at && 1 === preg_match( '/^startxref[\x00\t\n\x0C\r ]+(\d{1,18})/', substr( $tail, $at, 64 ), $found ) ) {
				$offset = (int) $found[1];

				if ( $offset > 0 && $offset < $size ) {
					return $offset;
				}
			}
		}

		throw new Unreadable( Unreadable::DAMAGED, 'The file has no startxref, or it points outside the file.' );
	}

	/**
	 * Read one section.
	 *
	 * @param int  $offset Where it is said to be.
	 * @param bool $newest Whether it is the newest, the one an update follows.
	 *
	 * @return array{0: Dictionary, 1: bool} Its trailer, and whether it is a stream.
	 *
	 * @throws Unreadable When it is not there.
	 * @since 1.0.0
	 */
	private function read_section( int $offset, bool $newest ): array {
		$at = $this->locate_section( $offset );

		if ( null === $at ) {
			throw new Unreadable( Unreadable::DAMAGED, 'There is no cross-reference section at byte ' . $offset . '.' );
		}

		// An update must point at the section where it actually is.
		if ( $newest ) {
			$this->startxref = $at[0];
		}

		return 'table' === $at[1]
			? array( $this->read_table( $at[0] ), false )
			: array( $this->read_xref_stream( $at[0] ), true );
	}

	/**
	 * Where a section really is: at the offset given, or -- for a file
	 * whose writer miscounted -- within a few hundred bytes of it.
	 *
	 * @param int $offset Where it is said to be.
	 *
	 * @return array{0: int, 1: string}|null The offset and `table` or
	 *                                       `stream`, or null.
	 * @since 1.0.0
	 */
	private function locate_section( int $offset ): ?array {
		$found = $this->section_at( $offset );

		if ( null !== $found ) {
			return array( $offset, $found );
		}

		$from   = max( 0, $offset - 512 );
		$window = $this->source->read( $from, 1024 );
		$best   = null;

		if ( preg_match_all( '/(?<![A-Za-z])xref(?=[\x00\t\n\x0C\r ])|(?<![0-9])\d{1,10}[\x00\t\n\x0C\r ]+\d{1,5}[\x00\t\n\x0C\r ]+obj/', $window, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as [ , $position ] ) {
				$candidate = $from + $position;
				$kind      = $this->section_at( $candidate );

				if ( null !== $kind && ( null === $best || abs( $candidate - $offset ) < abs( $best[0] - $offset ) ) ) {
					$best = array( $candidate, $kind );
				}
			}
		}

		return $best;
	}

	/**
	 * What kind of section starts at an offset, if any.
	 *
	 * @param int $offset A byte offset.
	 *
	 * @return string|null `table`, `stream` or null.
	 * @since 1.0.0
	 */
	private function section_at( int $offset ): ?string {
		$head   = $this->source->read( $offset, 512 );
		$parser = new Parser( $head, true );

		if ( $parser->keyword( 'xref' ) ) {
			return 'table';
		}

		try {
			$parser = new Parser( $head, true );

			if ( null !== $parser->object_header() ) {
				$dictionary = $parser->value();

				if ( $dictionary instanceof Dictionary && $dictionary->is( 'Type', 'XRef' ) ) {
					return 'stream';
				}
			}
		} catch ( \Throwable ) {
			// A dictionary longer than the piece read, or not one at all.
			// Read properly below, if this is where the section is said
			// to be.
			return $this->stream_section_at( $offset );
		}

		return null;
	}

	/**
	 * Whether a cross-reference stream starts at an offset, read in full.
	 *
	 * @param int $offset A byte offset.
	 *
	 * @return string|null `stream` or null.
	 * @since 1.0.0
	 */
	private function stream_section_at( int $offset ): ?string {
		try {
			$value = $this->object_at( $offset, null );
		} catch ( \Throwable ) {
			return null;
		}

		return $value instanceof Stream && $value->dictionary->is( 'Type', 'XRef' ) ? 'stream' : null;
	}

	/**
	 * Read a classic table and the trailer after it.
	 *
	 * @param int $offset Where `xref` is.
	 *
	 * @return Dictionary The trailer.
	 *
	 * @throws Unreadable When it is not a table.
	 * @since 1.0.0
	 */
	private function read_table( int $offset ): Dictionary {
		$head     = $this->source->read( $offset, 16 );
		$position = $offset + strpos( $head, 'xref' ) + 4;
		$buffer   = '';
		$start    = $position;

		// Tokens a piece at a time: a table is twenty bytes an object, and
		// a large file's is megabytes nobody needs in memory at once.
		$next = function () use ( &$buffer, &$start, &$position ): ?string {
			while ( true ) {
				$relative = $position - $start;
				$skip     = strspn( $buffer, Parser::SPACE, $relative );

				if ( $relative + $skip + 64 > strlen( $buffer ) && $start + strlen( $buffer ) < $this->source->size ) {
					$buffer = substr( $buffer, $relative ) . $this->source->read( $start + strlen( $buffer ), 262144 );
					$start  = $position;
					continue;
				}

				$relative += $skip;
				$length    = strcspn( $buffer, Parser::SPACE, $relative );

				if ( 0 === $length ) {
					return null;
				}

				$position = $start + $relative + $length;

				return substr( $buffer, $relative, $length );
			}
		};

		$found = 0;

		while ( true ) {
			$token = $next();

			if ( null === $token ) {
				throw new Unreadable( Unreadable::DAMAGED, 'A cross-reference table ends without a trailer.' );
			}

			// `trailer<<` with no space is written by some tools.
			if ( str_starts_with( $token, 'trailer' ) ) {
				$position -= strlen( $token );
				break;
			}

			$count = $next();

			if ( 1 !== preg_match( '/^\d{1,10}$/', $token ) || null === $count || 1 !== preg_match( '/^\d{1,10}$/', $count ) ) {
				throw new Unreadable( Unreadable::DAMAGED, 'A cross-reference table has a subsection that does not start with two numbers.' );
			}

			$first = (int) $token;
			$found += (int) $count;

			if ( $first + (int) $count > self::MAX_OBJECTS || $found > self::MAX_OBJECTS ) {
				throw new Unreadable( Unreadable::TOO_LARGE, 'The file numbers more than ' . self::MAX_OBJECTS . ' objects.' );
			}

			for ( $index = 0; $index < (int) $count; $index++ ) {
				$where      = $next();
				$generation = $next();
				$kind       = $next();

				if ( null === $kind || ! ctype_digit( (string) $where ) || ! ctype_digit( (string) $generation ) || ! in_array( $kind, array( 'n', 'f' ), true ) ) {
					throw new Unreadable( Unreadable::DAMAGED, 'A cross-reference table has an entry that is not an offset, a generation and n or f.' );
				}

				if ( 0 === $index % 4096 ) {
					$this->check_time();
				}

				if ( 'n' === $kind && (int) $where > 0 ) {
					$this->note( $first + $index, ( (int) $where << 16 ) | min( 65535, (int) $generation ) );
				} elseif ( ! isset( $this->entries[ $first + $index ] ) ) {
					$this->freed[] = $first + $index;
				}
			}
		}

		$parser = new Parser( $this->source->read( $position, 65536 ), true );

		if ( ! $parser->keyword( 'trailer' ) ) {
			throw new Unreadable( Unreadable::DAMAGED, 'A cross-reference table has no trailer.' );
		}

		$trailer = $parser->value();

		if ( ! $trailer instanceof Dictionary ) {
			throw new Unreadable( Unreadable::DAMAGED, 'A trailer is not a dictionary.' );
		}

		return $trailer;
	}

	/**
	 * Read a cross-reference stream.
	 *
	 * @param int $offset Where its object starts.
	 *
	 * @return Dictionary Its dictionary, which is its trailer.
	 *
	 * @throws Unreadable When it is not one.
	 * @since 1.0.0
	 */
	private function read_xref_stream( int $offset ): Dictionary {
		$stream = $this->object_at( $offset, null );

		if ( ! $stream instanceof Stream || ! $stream->dictionary->is( 'Type', 'XRef' ) ) {
			throw new Unreadable( Unreadable::DAMAGED, 'There is no cross-reference stream at byte ' . $offset . '.' );
		}

		$dictionary = $stream->dictionary;
		$data       = $this->stream_data( $stream );
		$widths     = array_map( fn( $width ) => $width instanceof Token ? (int) $width->integer() : -1, (array) $this->resolve( $dictionary->get( 'W' ) ) );

		if ( 3 !== count( $widths ) || min( $widths ) < 0 || max( $widths ) > 8 || 0 === $widths[1] ) {
			throw new Unreadable( Unreadable::DAMAGED, 'A cross-reference stream has no usable /W.' );
		}

		$size  = $dictionary->integer( 'Size' ) ?? 0;
		$index = $this->resolve( $dictionary->get( 'Index' ) );
		$index = is_array( $index ) ? array_map( static fn( $value ) => $value instanceof Token ? (int) $value->integer() : -1, $index ) : array( 0, $size );
		$row   = array_sum( $widths );
		$at    = 0;
		$total = 0;

		for ( $pair = 0; $pair + 1 < count( $index ); $pair += 2 ) {
			[ $first, $count ] = array( $index[ $pair ], $index[ $pair + 1 ] );
			$total            += max( 0, $count );

			if ( $first < 0 || $count < 0 || $first + $count > self::MAX_OBJECTS || $total > self::MAX_OBJECTS ) {
				throw new Unreadable( Unreadable::TOO_LARGE, 'A cross-reference stream numbers more objects than are read.' );
			}

			for ( $number = $first; $number < $first + $count; $number++ ) {
				if ( $at + $row > strlen( $data ) ) {
					// Shorter than it says: what it has is kept.
					return $dictionary;
				}

				$fields = array();

				foreach ( $widths as $width ) {
					$value = 0;

					for ( $byte = 0; $byte < $width; $byte++ ) {
						$value = ( $value << 8 ) | ord( $data[ $at++ ] );
					}

					$fields[] = $value;
				}

				$type = 0 === $widths[0] ? 1 : $fields[0];

				$this->note(
					$number,
					match ( $type ) {
						1       => $fields[1] > 0 ? ( $fields[1] << 16 ) | min( 65535, $fields[2] ) : self::FREE,
						2       => -( ( $fields[1] << 20 ) | min( 0xFFFFF, $fields[2] ) ) - 1,
						default => self::FREE,
					}
				);
			}
		}

		return $dictionary;
	}

	/**
	 * Note where an object is, unless a newer section already said.
	 *
	 * @param int $number Its number.
	 * @param int $entry  Where it is, encoded.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function note( int $number, int $entry ): void {
		if ( ! isset( $this->entries[ $number ] ) ) {
			$this->entries[ $number ] = $entry;
		}
	}
}
