<?php
/**
 * One parcel's packing slip.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Models\Templates;

/**
 * What is in a parcel and who it is for.
 *
 * @since 1.0.0
 */
final readonly class Parcel {

	/**
	 * Describe one.
	 *
	 * @since 1.0.0
	 *
	 * @param list<string>                               $to      The address, the name first.
	 * @param list<array{0: string, 1: int}>             $items   Each thing in it, and how many.
	 * @param array<string, string>|list<array{0: string, 1: string}> $details A label to each value: the order's number, its date.
	 */
	public function __construct(
		public array $to,
		public array $items,
		public array $details = array(),
	) {}
}
