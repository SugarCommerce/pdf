<?php
/**
 * A PDF this cannot read.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

/**
 * Class Unreadable
 *
 * Why a file could not be read, as a word a caller can act on, and a
 * sentence for a log.
 *
 * @since 1.6.0
 */
final class Unreadable extends \RuntimeException {

	/**
	 * Not a PDF at all, or not a file.
	 *
	 * @since 1.6.0
	 */
	public const string NOT_PDF = 'not_pdf';

	/**
	 * Encrypted: its objects cannot be read without the key, and an update
	 * written in the clear would not be read by anything.
	 *
	 * @since 1.6.0
	 */
	public const string ENCRYPTED = 'encrypted';

	/**
	 * Damaged: its cross-reference table, or an object it needs, is not
	 * where it says or not what it says.
	 *
	 * @since 1.6.0
	 */
	public const string DAMAGED = 'damaged';

	/**
	 * Made with something this does not read: a filter, a predictor.
	 *
	 * @since 1.6.0
	 */
	public const string UNSUPPORTED = 'unsupported';

	/**
	 * Larger than the limits: a stream that inflates past them, more pages
	 * or objects than are read.
	 *
	 * @since 1.6.0
	 */
	public const string TOO_LARGE = 'too_large';

	/**
	 * Not finished inside the time it was given.
	 *
	 * @since 1.6.0
	 */
	public const string TOO_SLOW = 'too_slow';

	/**
	 * A file that cannot be read.
	 *
	 * @since 1.6.0
	 *
	 * @param string          $reason   One of the constants.
	 * @param string          $message  What was wrong, for a log.
	 * @param \Throwable|null $previous What it came from.
	 */
	public function __construct( public readonly string $reason, string $message, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
	}
}
