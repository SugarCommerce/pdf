<?php
/**
 * Reading PDF objects out of bytes.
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
 * The object syntax of ISO 32000 §7.3: names, numbers, strings,
 * arrays, dictionaries and references, from a run of bytes. A string is
 * kept as written and a number as its digits, so what is read can be
 * written back byte for byte.
 *
 * The bytes may be a piece of a file. Reaching their end part-way through
 * an object throws \LengthException when there is more to read -- the
 * caller reads a larger piece and asks again -- and Unreadable when there
 * is not.
 *
 * @internal Used by {@see Reader}.
 *
 * @since 1.6.0
 */
final class Parser {

	/**
	 * How deeply arrays and dictionaries may nest. Real files stay under
	 * ten; a file of a million `[` is an attack on the stack.
	 *
	 * @since 1.6.0
	 */
	public const int MAX_DEPTH = 100;

	/**
	 * How many values one object may hold. A page tree of a hundred thousand
	 * pages in one list has that many; thirty million zeroes compress to
	 * nothing and read to gigabytes.
	 *
	 * @since 1.7.0
	 */
	public const int MAX_VALUES = 500000;

	/**
	 * The six white-space bytes (§7.2.3).
	 *
	 * @since 1.6.0
	 */
	public const string SPACE = "\x00\t\n\x0C\r ";

	/**
	 * White space and the delimiters: where a token ends.
	 *
	 * @since 1.6.0
	 */
	public const string ENDS = "\x00\t\n\x0C\r ()<>[]{}/%";

	/**
	 * Where the next byte is read from.
	 *
	 * @since 1.6.0
	 *
	 * @var int
	 */
	public int $position = 0;

	/**
	 * How many bytes there are.
	 *
	 * @var int
	 */
	private int $length;

	/**
	 * How many values have been read.
	 *
	 * @var int
	 */
	private int $values = 0;

	/**
	 * Start reading.
	 *
	 * @since 1.6.0
	 *
	 * @param string $bytes    What to read.
	 * @param bool   $complete Whether these are all the bytes there are.
	 */
	public function __construct( private readonly string $bytes, private readonly bool $complete = true ) {
		$this->length = strlen( $bytes );
	}

	/**
	 * Step over white space and comments.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public function skip_space(): void {
		while ( $this->position < $this->length ) {
			$this->position += strspn( $this->bytes, self::SPACE, $this->position );

			if ( $this->position < $this->length && '%' === $this->bytes[ $this->position ] ) {
				$this->position += strcspn( $this->bytes, "\r\n", $this->position );
				continue;
			}

			return;
		}
	}

	/**
	 * Whether a keyword comes next, and if so step past it.
	 *
	 * @since 1.6.0
	 *
	 * @param string $word The keyword: `obj`, `stream`, `trailer`.
	 *
	 * @return bool
	 */
	public function keyword( string $word ): bool {
		$this->skip_space();

		$end = $this->position + strlen( $word );

		if ( substr( $this->bytes, $this->position, strlen( $word ) ) !== $word ) {
			$this->need( $end );

			return false;
		}

		// `streamer` is not `stream`.
		if ( $end < $this->length && ! str_contains( self::ENDS, $this->bytes[ $end ] ) ) {
			return false;
		}

		$this->position = $end;

		return true;
	}

	/**
	 * `12 0 obj`: the number and generation of the object that follows.
	 *
	 * @since 1.6.0
	 *
	 * @return array{0: int, 1: int}|null Null when that is not what is here.
	 */
	public function object_header(): ?array {
		$this->skip_space();

		$this->need( $this->position + 32 );

		if ( 1 !== preg_match( '/\G(\d{1,10})[\x00\t\n\x0C\r ]+(\d{1,5})[\x00\t\n\x0C\r ]*obj(?![^\x00\t\n\x0C\r ()<>\[\]{}\/%])/', $this->bytes, $found, 0, $this->position ) ) {
			return null;
		}

		$this->position += strlen( $found[0] );

		return array( (int) $found[1], (int) $found[2] );
	}

	/**
	 * The next value.
	 *
	 * @since 1.6.0
	 *
	 * @param int $depth How deep in arrays and dictionaries this is.
	 *
	 * @return mixed A Name, Reference, Text, Token, Dictionary or list.
	 *
	 * @throws Unreadable When what is here is not a value.
	 */
	public function value( int $depth = 0 ): mixed {
		if ( $depth > self::MAX_DEPTH ) {
			throw new Unreadable( Unreadable::DAMAGED, 'Arrays or dictionaries nest deeper than ' . self::MAX_DEPTH . '.' );
		}

		if ( ++$this->values > self::MAX_VALUES ) {
			throw new Unreadable( Unreadable::TOO_LARGE, 'An object holds more than ' . self::MAX_VALUES . ' values.' );
		}

		$this->skip_space();
		$this->need( $this->position + 1 );

		$byte = $this->bytes[ $this->position ];

		return match ( true ) {
			'/' === $byte                                                       => $this->name(),
			'(' === $byte                                                       => $this->literal(),
			'<' === $byte && '<' === ( $this->bytes[ $this->position + 1 ] ?? $this->need( $this->position + 2 ) ) => $this->dictionary( $depth ),
			'<' === $byte                                                       => $this->hex(),
			'[' === $byte                                                       => $this->array( $depth ),
			str_contains( '+-.0123456789', $byte )                              => $this->number(),
			default                                                             => $this->word(),
		};
	}

	/**
	 * Throw when the bytes end before a position.
	 *
	 * @param int $end The position that has to be inside them.
	 *
	 * @return string An empty string, so it can stand in an expression.
	 *
	 * @throws \LengthException When there is more of the file to read.
	 * @throws Unreadable       When there is not.
	 * @since 1.0.0
	 */
	private function need( int $end ): string {
		if ( $end <= $this->length ) {
			return '';
		}

		if ( ! $this->complete ) {
			throw new \LengthException( 'More bytes are needed.' );
		}

		// Only a problem for a caller that needed whole bytes: a keyword
		// asked for at the very end is simply not there.
		if ( $this->position >= $this->length ) {
			throw new Unreadable( Unreadable::DAMAGED, 'The file ends in the middle of an object.' );
		}

		return '';
	}

	/**
	 * A name object, `/Name`, as written.
	 *
	 * @return Name
	 * @since 1.0.0
	 */
	private function name(): Name {
		++$this->position;

		$length = strcspn( $this->bytes, self::ENDS, $this->position );
		$this->need( $this->position + $length + 1 );

		$name            = substr( $this->bytes, $this->position, $length );
		$this->position += $length;

		return new Name( $name );
	}

	/**
	 * `(a string)`, with nested brackets and escapes.
	 *
	 * @return Text
	 * @since 1.0.0
	 */
	private function literal(): Text {
		$start = $this->position;
		$depth = 0;

		while ( true ) {
			$this->position += strcspn( $this->bytes, '()\\', $this->position );
			$this->need( $this->position + 1 );

			$byte = $this->bytes[ $this->position ];

			if ( '\\' === $byte ) {
				$this->need( $this->position + 2 );
				$this->position += 2;
				continue;
			}

			++$this->position;
			$depth += '(' === $byte ? 1 : -1;

			if ( 0 === $depth ) {
				return new Text( substr( $this->bytes, $start, $this->position - $start ) );
			}
		}
	}

	/**
	 * A hex string, `<48656C6C6F>`, kept as written once its digits are
	 * checked.
	 *
	 * @return Text
	 * @since 1.0.0
	 */
	private function hex(): Text {
		$end = strpos( $this->bytes, '>', $this->position );

		if ( false === $end ) {
			$this->need( $this->length + 1 );
			throw new Unreadable( Unreadable::DAMAGED, 'A hex string is not closed.' );
		}

		$raw = substr( $this->bytes, $this->position, $end + 1 - $this->position );

		if ( 1 !== preg_match( '/^<[0-9A-Fa-f\x00\t\n\x0C\r ]*>$/', $raw ) ) {
			throw new Unreadable( Unreadable::DAMAGED, 'A hex string holds something other than hex digits.' );
		}

		$this->position = $end + 1;

		return new Text( $raw );
	}

	/**
	 * An array, `[ … ]`, and everything in it.
	 *
	 * @param int $depth How deep this is.
	 *
	 * @return list<mixed>
	 * @since 1.0.0
	 */
	private function array( int $depth ): array {
		++$this->position;

		$items = array();

		while ( true ) {
			$this->skip_space();
			$this->need( $this->position + 1 );

			if ( ']' === $this->bytes[ $this->position ] ) {
				++$this->position;

				return $items;
			}

			$items[] = $this->value( $depth + 1 );
		}
	}

	/**
	 * A dictionary, `<< /Key value … >>`, and everything in it.
	 *
	 * @param int $depth How deep this is.
	 *
	 * @return Dictionary
	 * @since 1.0.0
	 */
	private function dictionary( int $depth ): Dictionary {
		$this->position += 2;

		$entries = array();

		while ( true ) {
			$this->skip_space();
			$this->need( $this->position + 2 );

			if ( '>>' === substr( $this->bytes, $this->position, 2 ) ) {
				$this->position += 2;

				return new Dictionary( $entries );
			}

			$key = $this->value( $depth + 1 );

			if ( ! $key instanceof Name ) {
				throw new Unreadable( Unreadable::DAMAGED, 'A dictionary has a key that is not a name.' );
			}

			$this->skip_space();
			$this->need( $this->position + 2 );

			// `/Key >>` -- a key with no value. Some writers do it; a reader
			// takes the value as null, which is the same as no entry.
			if ( '>>' === substr( $this->bytes, $this->position, 2 ) ) {
				continue;
			}

			$entries[ $key->value ] = $this->value( $depth + 1 );
		}
	}

	/**
	 * A number, or the `12 0 R` a whole number can begin.
	 *
	 * @return Token|Reference
	 * @since 1.0.0
	 */
	private function number(): Token|Reference {
		$length = strspn( $this->bytes, '+-.0123456789', $this->position );
		$this->need( $this->position + $length + 1 );

		$raw             = substr( $this->bytes, $this->position, $length );
		$this->position += $length;
		$token           = new Token( $raw );

		if ( ! $token->is_number() ) {
			// `--5`, `1.2.3`: written by tools that should not have, and
			// read by every viewer as 0.
			return new Token( '0' );
		}

		if ( 1 !== preg_match( '/^\d{1,10}$/', $raw ) ) {
			return $token;
		}

		// Up to `12 0 R` ahead, with what may be white space or a comment
		// between; looked at without moving unless it is one.
		$this->need( $this->position + 24 );

		if ( 1 === preg_match( '/\G[\x00\t\n\x0C\r ]+(\d{1,5})[\x00\t\n\x0C\r ]+R(?![^\x00\t\n\x0C\r ()<>\[\]{}\/%])/', $this->bytes, $found, 0, $this->position ) ) {
			$this->position += strlen( $found[0] );

			return new Reference( (int) $raw, (int) $found[1] );
		}

		return $token;
	}

	/**
	 * A keyword: `true`, `false`, `null`.
	 *
	 * @return Token
	 *
	 * @throws Unreadable When it is any other word.
	 * @since 1.0.0
	 */
	private function word(): Token {
		$length = strcspn( $this->bytes, self::ENDS, $this->position );
		$this->need( $this->position + $length + 1 );

		$word = substr( $this->bytes, $this->position, $length );

		if ( ! in_array( $word, array( 'true', 'false', 'null' ), true ) ) {
			throw new Unreadable( Unreadable::DAMAGED, 'Expected a value and found ' . ( '' === $word ? 'a stray delimiter' : '"' . substr( $word, 0, 20 ) . '"' ) . '.' );
		}

		$this->position += $length;

		return new Token( $word );
	}
}
