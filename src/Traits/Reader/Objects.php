<?php
/**
 * A PDF's objects, by number.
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
use SugarCommerce\Pdf\Reading\Reference;
use SugarCommerce\Pdf\Reading\Stream;
use SugarCommerce\Pdf\Reading\Token;
use SugarCommerce\Pdf\Reading\Unreadable;

/**
 * An object read where the cross-reference sections say it is -- in the
 * file, or packed in an object stream -- and, for a file whose offsets
 * are wrong, found by looking for it.
 *
 * Part of {@see \SugarCommerce\Pdf\Reading\Reader}: only the class uses it.
 *
 * @since 1.6.0
 */
trait Objects {

	/**
	 * Objects already read, by number.
	 *
	 * @var array<int, mixed>
	 */
	private array $cache = array();

	/**
	 * Object streams already opened: their bytes, where their objects
	 * start, and each object's offset by number and by index.
	 *
	 * @var array<int, array{data: string, first: int, numbers: list<int>, offsets: list<int>}>
	 */
	private array $object_streams = array();

	/**
	 * Object streams being opened, by number.
	 *
	 * @var array<int, true>
	 */
	private array $opening = array();

	/**
	 * Every `n g obj` found by reading the whole file, by number; null
	 * until a bad offset made it necessary.
	 *
	 * @var array<int, int>|null
	 */
	private ?array $scanned = null;

	/**
	 * An object, by number.
	 *
	 * @since 1.6.0
	 *
	 * @param int $number The object's number.
	 *
	 * @return mixed Null for one that is free or not there, which is what
	 *               the format says a reference to it means.
	 *
	 * @throws Unreadable When the file cannot be read for it.
	 */
	public function object( int $number ): mixed {
		if ( array_key_exists( $number, $this->cache ) ) {
			return $this->cache[ $number ];
		}

		// A bound: a page tree of a hundred thousand pages is read once
		// and does not need keeping.
		if ( count( $this->cache ) > 20000 ) {
			$this->cache = array();
		}

		$entry = $this->entries[ $number ] ?? null;

		if ( null === $entry || self::FREE === $entry ) {
			$value = null;
		} elseif ( $entry >= 0 ) {
			try {
				$value = $this->object_at( $entry >> 16, $number );
			} catch ( Unreadable $exception ) {
				if ( Unreadable::DAMAGED !== $exception->reason ) {
					throw $exception;
				}

				$value = $this->recovered( $number );
			}
		} else {
			$packed = -( $entry + 1 );
			$value  = $this->packed( $packed >> 20, $packed & 0xFFFFF, $number );
		}

		$this->cache[ $number ] = $value;

		return $value;
	}

	/**
	 * A value with any reference followed to what it points at.
	 *
	 * @since 1.6.0
	 *
	 * @param mixed $value A value.
	 *
	 * @return mixed
	 */
	public function resolve( mixed $value ): mixed {
		for ( $hops = 0; $value instanceof Reference && $hops < 32; $hops++ ) {
			$value = $this->object( $value->number );
		}

		return $value instanceof Reference ? null : $value;
	}

	/**
	 * A stream's bytes with its filters undone.
	 *
	 * @since 1.6.0
	 *
	 * @param Stream $stream The stream.
	 *
	 * @return string
	 *
	 * @throws Unreadable When it cannot be read or decoded.
	 */
	public function stream_data( Stream $stream ): string {
		$dictionary = $stream->dictionary;
		$filters    = $this->resolve( $dictionary->get( 'Filter' ) );
		$params     = $this->resolve( $dictionary->get( 'DecodeParms' ) );

		if ( is_array( $filters ) ) {
			$filters = array_map( $this->resolve( ... ), $filters );
		}

		if ( is_array( $params ) ) {
			$params = array_map( $this->resolve( ... ), $params );
		}

		return Filters::decode( $this->stream_bytes( $stream ), $filters, $params, self::MAX_STREAM );
	}

	/**
	 * A stream's bytes as they are in the file, filters and all: what a
	 * copy of the stream into another file carries across.
	 *
	 * @since 1.7.0
	 *
	 * @param Stream $stream The stream.
	 *
	 * @return string
	 *
	 * @throws Unreadable When it is larger than is read, or never ends.
	 */
	public function raw_stream( Stream $stream ): string {
		return $this->stream_bytes( $stream );
	}

	/**
	 * The object at an offset in the file.
	 *
	 * @param int      $offset   Where `n g obj` starts.
	 * @param int|null $expected The number it should have, when known.
	 *
	 * @return mixed
	 *
	 * @throws Unreadable When there is no such object there.
	 * @since 1.0.0
	 */
	private function object_at( int $offset, ?int $expected ): mixed {
		for ( $span = 4096; ; $span *= 4 ) {
			$bytes    = $this->source->read( $offset, $span );
			$complete = $offset + strlen( $bytes ) >= $this->source->size;
			$parser   = new Parser( $bytes, $complete );

			try {
				$header = $parser->object_header();

				if ( null === $header || ( null !== $expected && $header[0] !== $expected ) ) {
					throw new Unreadable( Unreadable::DAMAGED, 'Object ' . $expected . ' is not at byte ' . $offset . '.' );
				}

				$value = $parser->value();

				if ( ! $value instanceof Dictionary || ! $parser->keyword( 'stream' ) ) {
					return $value;
				}

				// The keyword is followed by CRLF or LF, and then the data.
				$start = $parser->position;

				if ( ! $complete && $start + 2 > strlen( $bytes ) ) {
					throw new \LengthException( 'More bytes are needed.' );
				}

				$start += "\r\n" === substr( $bytes, $start, 2 ) ? 2 : ( in_array( $bytes[ $start ] ?? '', array( "\n", "\r" ), true ) ? 1 : 0 );

				return new Stream( $value, $offset + $start );
			} catch ( \LengthException ) {
				if ( $span >= self::MAX_STREAM ) {
					throw new Unreadable( Unreadable::TOO_LARGE, 'An object at byte ' . $offset . ' is larger than is read.' );
				}
			}
		}
	}

	/**
	 * A stream's raw bytes.
	 *
	 * By its `/Length` when that ends at `endstream`, as it should; by
	 * looking for `endstream` when it does not.
	 *
	 * @param Stream $stream The stream.
	 *
	 * @return string
	 *
	 * @throws Unreadable When it is larger than is read, or never ends.
	 * @since 1.0.0
	 */
	private function stream_bytes( Stream $stream ): string {
		$length = $this->resolve( $stream->dictionary->get( 'Length' ) );
		$length = $length instanceof Token ? $length->integer() : null;

		if ( null !== $length && $length >= 0 ) {
			if ( $length > self::MAX_STREAM ) {
				throw new Unreadable( Unreadable::TOO_LARGE, 'A stream this has to read is ' . $length . ' bytes.' );
			}

			$after = ltrim( $this->source->read( $stream->offset + $length, 32 ), Parser::SPACE );

			if ( str_starts_with( $after, 'endstream' ) ) {
				return $this->source->read( $stream->offset, $length );
			}
		}

		$data = '';

		for ( $at = $stream->offset; $at < $this->source->size && strlen( $data ) <= self::MAX_STREAM; $at += 1048576 ) {
			$data .= $this->source->read( $at, 1048576 );
			$end   = strpos( $data, 'endstream', max( 0, strlen( $data ) - 1048576 - 9 ) );

			if ( false !== $end ) {
				$data = substr( $data, 0, $end );

				// The end-of-line before `endstream` is not data.
				if ( str_ends_with( $data, "\r\n" ) ) {
					return substr( $data, 0, -2 );
				}

				return str_ends_with( $data, "\n" ) || str_ends_with( $data, "\r" ) ? substr( $data, 0, -1 ) : $data;
			}
		}

		throw new Unreadable( Unreadable::DAMAGED, 'A stream at byte ' . $stream->offset . ' has no end.' );
	}

	/**
	 * An object packed in an object stream.
	 *
	 * @param int $container The object stream's number.
	 * @param int $index     The object's place in it.
	 * @param int $number    The object's own number.
	 *
	 * @return mixed
	 *
	 * @throws Unreadable When the stream cannot be read.
	 * @since 1.0.0
	 */
	private function packed( int $container, int $index, int $number ): mixed {
		if ( ! isset( $this->object_streams[ $container ] ) ) {
			// An object stream is never itself packed in one.
			$entry = $this->entries[ $container ] ?? self::FREE;

			if ( $entry < 0 ) {
				throw new Unreadable( Unreadable::DAMAGED, 'Object ' . $number . ' is said to be in object ' . $container . ', which is not an object stream.' );
			}

			$stream = $this->object( $container );

			if ( ! $stream instanceof Stream || ! $stream->dictionary->is( 'Type', 'ObjStm' ) ) {
				throw new Unreadable( Unreadable::DAMAGED, 'Object ' . $number . ' is said to be in object ' . $container . ', which is not an object stream.' );
			}

			// What says how long it is, or how it is packed, may not be packed
			// inside it: that would be asked for by opening it, for ever.
			if ( isset( $this->opening[ $container ] ) ) {
				throw new Unreadable( Unreadable::DAMAGED, 'Object stream ' . $container . ' cannot be opened without an object that is inside it.' );
			}

			$this->opening[ $container ] = true;

			try {
				$this->open_object_stream( $container, $stream );
			} finally {
				unset( $this->opening[ $container ] );
			}
		}

		$opened = $this->object_streams[ $container ];
		$place  = ( $opened['numbers'][ $index ] ?? null ) === $number ? $index : array_search( $number, $opened['numbers'], true );

		if ( false === $place ) {
			return null;
		}

		$parser           = new Parser( $opened['data'], true );
		$parser->position = $opened['first'] + $opened['offsets'][ $place ];

		return $parser->value();
	}

	/**
	 * Open an object stream: its bytes and the table of numbers and
	 * offsets at its start.
	 *
	 * @param int    $container Its number.
	 * @param Stream $stream    It.
	 *
	 * @return void
	 *
	 * @throws Unreadable When its table cannot be read.
	 * @since 1.0.0
	 */
	private function open_object_stream( int $container, Stream $stream ): void {
		$this->check_time();

		$count = $stream->dictionary->integer( 'N' ) ?? -1;
		$first = $stream->dictionary->integer( 'First' ) ?? -1;

		if ( $count < 0 || $first < 0 || $count > 1000000 ) {
			throw new Unreadable( Unreadable::DAMAGED, 'Object stream ' . $container . ' has no usable /N or /First.' );
		}

		$data   = $this->stream_data( $stream );
		$header = preg_split( '/[\x00\t\n\x0C\r ]+/', trim( substr( $data, 0, $first ), Parser::SPACE ) );
		$pairs  = array_chunk( array_slice( false === $header ? array() : $header, 0, $count * 2 ), 2 );

		$numbers = array();
		$offsets = array();

		foreach ( $pairs as $pair ) {
			if ( 2 !== count( $pair ) || ! ctype_digit( $pair[0] ) || ! ctype_digit( $pair[1] ) ) {
				throw new Unreadable( Unreadable::DAMAGED, 'Object stream ' . $container . ' has a table that is not pairs of numbers.' );
			}

			$numbers[] = (int) $pair[0];
			$offsets[] = (int) $pair[1];
		}

		// A few kept open: a page tree's objects are usually in one or two.
		// No more of them together than one may be, or sixteen that inflate
		// from nothing would be a gigabyte. The oldest is closed by its
		// number; array_shift() would number the rest again, and one stream
		// would be read as another.
		$held = strlen( $data ) + array_sum( array_map( static fn( array $opened ): int => strlen( $opened['data'] ), $this->object_streams ) );

		while ( array() !== $this->object_streams && ( count( $this->object_streams ) >= 16 || $held > self::MAX_STREAM ) ) {
			$oldest = array_key_first( $this->object_streams );
			$held  -= strlen( $this->object_streams[ $oldest ]['data'] );

			unset( $this->object_streams[ $oldest ] );
		}

		$this->object_streams[ $container ] = array(
			'data'    => $data,
			'first'   => $first,
			'numbers' => $numbers,
			'offsets' => $offsets,
		);
	}

	/**
	 * An object found by looking through the file for it, when the
	 * offset it was given was wrong.
	 *
	 * @param int $number The object's number.
	 *
	 * @return mixed Null when it is not found either.
	 * @since 1.0.0
	 */
	private function recovered( int $number ): mixed {
		if ( null === $this->scanned ) {
			$this->scanned = array();

			for ( $at = 0; $at < $this->source->size; $at += 1048576 ) {
				$this->check_time();

				// Overlapping, so a header across the join is still seen.
				$piece = $this->source->read( $at, 1048576 + 32 );

				if ( preg_match_all( '/(?<![0-9])(\d{1,10})[\x00\t\n\x0C\r ]+\d{1,5}[\x00\t\n\x0C\r ]+obj(?![A-Za-z])/', $piece, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
					foreach ( $matches as $match ) {
						if ( $match[0][1] < 1048576 ) {
							$this->scanned[ (int) $match[1][0] ] = $at + $match[0][1];
						}
					}
				}
			}
		}

		if ( ! isset( $this->scanned[ $number ] ) ) {
			return null;
		}

		try {
			return $this->object_at( $this->scanned[ $number ], $number );
		} catch ( Unreadable ) {
			return null;
		}
	}
}
