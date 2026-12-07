<?php
/**
 * A PDF file, read a piece at a time.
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
 * An open file and the pieces of it asked for. A PDF is read from its end
 * and then by the offsets its tables give, so the whole of a large file is
 * never in memory -- only the objects that are looked at.
 *
 * @internal Used by {@see Reader}.
 *
 * @since 1.6.0
 */
final class Source {

	/**
	 * The open file.
	 *
	 * @var resource
	 */
	private $handle;

	/**
	 * Its size in bytes.
	 *
	 * @since 1.6.0
	 *
	 * @var int
	 */
	public readonly int $size;

	/**
	 * Open a file.
	 *
	 * @since 1.6.0
	 *
	 * @param string $path A file on this server.
	 *
	 * @throws Unreadable When it is not a file that can be opened.
	 */
	public function __construct( public readonly string $path ) {
		// No stream wrapper, as for a font or a picture: phar:// and the
		// rest are not files on this server.
		if ( 1 === preg_match( '#^[a-z][a-z0-9+.-]*://#i', $path ) || str_contains( $path, "\0" ) || ! is_file( $path ) ) {
			throw new Unreadable( Unreadable::NOT_PDF, 'There is no file at ' . $path . '.' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A large file read in pieces; WP_Filesystem has no seek.
		$handle = fopen( $path, 'rb' );

		if ( false === $handle ) {
			throw new Unreadable( Unreadable::NOT_PDF, 'Could not open ' . $path . '.' );
		}

		$this->handle = $handle;
		$this->size   = (int) filesize( $path );
	}

	/**
	 * Close the file.
	 *
	 * @since 1.6.0
	 */
	public function __destruct() {
		if ( is_resource( $this->handle ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with the fopen above.
			fclose( $this->handle );
		}
	}

	/**
	 * Bytes from a position.
	 *
	 * @since 1.6.0
	 *
	 * @param int $offset Where to start.
	 * @param int $length How many, at most.
	 *
	 * @return string Fewer when the file ends first.
	 */
	public function read( int $offset, int $length ): string {
		if ( $offset < 0 || $offset >= $this->size || $length <= 0 ) {
			return '';
		}

		fseek( $this->handle, $offset );

		$bytes = '';

		while ( strlen( $bytes ) < $length && ! feof( $this->handle ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See fopen above.
			$piece = fread( $this->handle, max( 1, min( $length - strlen( $bytes ), 1048576 ) ) );

			if ( false === $piece || '' === $piece ) {
				break;
			}

			$bytes .= $piece;
		}

		return $bytes;
	}

	/**
	 * The handle, for copying the file whole.
	 *
	 * @since 1.6.0
	 *
	 * @return resource
	 */
	public function handle() {
		rewind( $this->handle );

		return $this->handle;
	}
}
