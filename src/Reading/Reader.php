<?php
/**
 * Reading an existing PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An exception's message is for a log or the code that catches it, never printed as HTML.

use SugarCommerce\Pdf\Traits\Reader\CrossReference;
use SugarCommerce\Pdf\Traits\Reader\Objects;
use SugarCommerce\Pdf\Traits\Reader\Pages;

/**
 * Enough of a PDF to add to it: the cross-reference sections from the
 * newest back -- tables and the streams of PDF 1.5, hybrids, every
 * incremental update -- the objects they point at, in the file or packed
 * in object streams, and the page tree with what each page inherits.
 *
 * It does not read drawing, fonts or pictures, and does not decrypt. An
 * encrypted file is refused as soon as it is opened.
 *
 * @since 1.6.0
 */
final class Reader {

	use CrossReference;
	use Objects;
	use Pages;

	/**
	 * The most a stream this reads may decode to: a cross-reference or
	 * object stream. Real ones are a few hundred kilobytes.
	 *
	 * @since 1.6.0
	 */
	public const int MAX_STREAM = 67108864;

	/**
	 * The most objects a file may number.
	 *
	 * @since 1.6.0
	 */
	public const int MAX_OBJECTS = 8388608;

	/**
	 * The most pages read.
	 *
	 * @since 1.6.0
	 */
	public const int MAX_PAGES = 100000;

	/**
	 * The file.
	 *
	 * @since 1.6.0
	 *
	 * @var Source
	 */
	public readonly Source $source;

	/**
	 * When to give up, as a `microtime( true )`; 0 for never.
	 *
	 * @var float
	 */
	private float $deadline = 0.0;

	/**
	 * Open a PDF.
	 *
	 * @since 1.6.0
	 *
	 * @param string $path     A file on this server.
	 * @param float  $deadline When to give up, as a `microtime( true )`;
	 *                         0 for never.
	 *
	 * @throws Unreadable When it is not a PDF, is encrypted, or its
	 *                    cross-reference sections cannot be read.
	 */
	public function __construct( string $path, float $deadline = 0.0 ) {
		$this->source   = new Source( $path );
		$this->deadline = $deadline;

		$this->read_header();
		$this->read_cross_reference();

		if ( null !== $this->trailer->get( 'Encrypt' ) && ! ( $this->trailer->get( 'Encrypt' ) instanceof Token ) ) {
			throw new Unreadable( Unreadable::ENCRYPTED, 'The file is encrypted.' );
		}

		if ( ! $this->resolve( $this->trailer->get( 'Root' ) ) instanceof Dictionary ) {
			throw new Unreadable( Unreadable::DAMAGED, 'The file has no document catalogue.' );
		}
	}

	/**
	 * Stop when the time is up.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 *
	 * @throws Unreadable When it is.
	 */
	public function check_time(): void {
		if ( $this->deadline > 0 && microtime( true ) > $this->deadline ) {
			throw new Unreadable( Unreadable::TOO_SLOW, 'Reading the file took longer than it was given.' );
		}
	}

	/**
	 * The version in the header, `1.7`.
	 *
	 * @since 1.6.0
	 *
	 * @var string
	 */
	public string $version = '';

	/**
	 * Check the file starts as a PDF does.
	 *
	 * @return void
	 *
	 * @throws Unreadable When it does not.
	 * @since 1.0.0
	 */
	private function read_header(): void {
		$head = $this->source->read( 0, 1024 );

		// At the very start: offsets in the tables count from the first
		// byte of the file, and one with something in front of its header
		// has them all wrong by that much.
		if ( 1 !== preg_match( '/^%PDF-(\d\.\d)/', $head, $found ) ) {
			throw new Unreadable( Unreadable::NOT_PDF, 'The file does not begin with a PDF header.' );
		}

		$this->version = $found[1];
	}
}
