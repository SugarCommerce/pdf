<?php
/**
 * Why an excerpt could not be made.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.7.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Excerpting;

use SugarCommerce\Pdf\Reading\Unreadable;

/**
 * Class Refused
 *
 * An excerpt not made, and why: one of {@see Unreadable}'s reasons -- not
 * a PDF, encrypted, damaged, too large, too slow -- or that the excerpt
 * could not be written. Nothing is left at the target.
 *
 * @since 1.7.0
 */
final class Refused extends \RuntimeException {

	/**
	 * The excerpt could not be written where it was asked for.
	 *
	 * @since 1.7.0
	 */
	public const string UNWRITABLE = 'unwritable';

	/**
	 * A refusal.
	 *
	 * @since 1.7.0
	 *
	 * @param string          $reason   One of Unreadable's reasons, or self::UNWRITABLE.
	 * @param string          $message  What went wrong, for a log.
	 * @param \Throwable|null $previous What caused it.
	 */
	public function __construct( public readonly string $reason, string $message, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
	}

	/**
	 * The refusal for an original that could not be read.
	 *
	 * @since 1.7.0
	 *
	 * @param Unreadable $exception Why.
	 *
	 * @return self
	 */
	public static function unreadable( Unreadable $exception ): self {
		return new self( $exception->reason, $exception->getMessage(), $exception );
	}
}
