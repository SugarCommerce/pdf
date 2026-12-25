<?php
/**
 * One address label.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Models\Templates;

/**
 * Who a parcel is for.
 *
 * @since 1.0.0
 */
final readonly class AddressLabel {

	/**
	 * Describe one.
	 *
	 * @since 1.0.0
	 *
	 * @param list<string> $lines     The address as it goes on a parcel, the name first.
	 * @param string       $reference What tells the sender which parcel it is for, small in a corner: an order's number.
	 */
	public function __construct(
		public array $lines,
		public string $reference = '',
	) {}
}
