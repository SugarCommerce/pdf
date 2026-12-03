<?php
/**
 * A stream object read from a PDF.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.6.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Reading;

/**
 * Class Stream
 *
 * A stream's dictionary and where its bytes start in the file. The bytes
 * are not read until somebody asks for them, and most never are: a page's
 * drawing is carried across untouched, so nothing here reads it.
 *
 * @since 1.6.0
 */
final readonly class Stream {

	/**
	 * A stream.
	 *
	 * @since 1.6.0
	 *
	 * @param Dictionary $dictionary Its dictionary.
	 * @param int        $offset     Where its first byte is in the file.
	 */
	public function __construct( public Dictionary $dictionary, public int $offset ) {}
}
