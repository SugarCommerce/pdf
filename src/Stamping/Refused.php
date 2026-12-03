<?php
/**
 * A PDF that was not stamped.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Stamping;

use SugarCommerce\Pdf\Reading\Unreadable;

/**
 * Class Refused
 *
 * Thrown instead of writing a file that might not open. Nothing is left
 * at the target: the caller still has the original to hand over, which is
 * always better than a broken copy.
 *
 * `$reason` is one of {@see Unreadable}'s constants -- `encrypted`,
 * `damaged`, `unsupported`, `too_large`, `too_slow`, `not_pdf` -- or
 * `unwritable` when the copy could not be written.
 *
 * @since 1.6.0
 */
final class Refused extends \RuntimeException {

	/**
	 * The copy could not be written.
	 *
	 * @since 1.6.0
	 */
	public const string UNWRITABLE = 'unwritable';

	/**
	 * A refusal.
	 *
	 * @since 1.6.0
	 *
	 * @param string          $reason   Why, as a word.
	 * @param string          $message  Why, as a sentence for a log.
	 * @param \Throwable|null $previous What it came from.
	 */
	public function __construct( public readonly string $reason, string $message, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
	}

	/**
	 * A refusal for a file that could not be read.
	 *
	 * @since 1.6.0
	 *
	 * @param Unreadable $exception Why.
	 *
	 * @return self
	 */
	public static function unreadable( Unreadable $exception ): self {
		return new self( $exception->reason, $exception->getMessage(), $exception );
	}
}
