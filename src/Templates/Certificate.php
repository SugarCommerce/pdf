<?php
/**
 * Certificate template.
 *
 * @package   SugarCommerce\Pdf
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Templates;

use SugarCommerce\Pdf\Document;
use SugarCommerce\Pdf\Image;
use SugarCommerce\Pdf\Models\Align;
use SugarCommerce\Pdf\Models\Fit;
use SugarCommerce\Pdf\Models\Font;
use SugarCommerce\Pdf\Models\Orientation;
use SugarCommerce\Pdf\Models\PageSize;
use SugarCommerce\Pdf\Models\Templates\Branding;

/**
 * One page, on its side, that says somebody did something: a course
 * finished, a workshop attended.
 *
 * The name is the largest thing on it, because that is what whoever is
 * given one looks for first. A long name or title steps down in size, then
 * goes on to a second line, and is never cut short.
 *
 * Every word is the caller's, already in their reader's language: what one
 * of these says is different for every use, so there is no wording built in.
 *
 * @since 1.0.0
 */
final readonly class Certificate {

	/**
	 * How far the frame is from the paper's edge.
	 */
	private const float FRAME = 28.0;

	/**
	 * How far the words are from it.
	 */
	private const float MARGIN = 72.0;

	/**
	 * How tall the logo is.
	 */
	private const float LOGO = 44.0;

	/**
	 * The room between two details along the foot.
	 */
	private const float GAP = 24.0;

	/**
	 * Describe a certificate.
	 *
	 * @since 1.0.0
	 *
	 * @param Branding              $branding  Who gives it: a logo, or the name where there is none.
	 * @param string                $heading   What it is: "Certificate of completion".
	 * @param string                $name      Whose it is.
	 * @param string                $statement What they did: "has completed".
	 * @param string                $title     What of: the course.
	 * @param array<string, string> $details   Along the foot, a label to each value: when, who signed it, its number. As many as three.
	 * @param PageSize              $size      Paper size.
	 */
	public function __construct(
		public Branding $branding,
		public string $heading,
		public string $name,
		public string $statement,
		public string $title,
		public array $details = array(),
		public PageSize $size = PageSize::A4,
	) {}

	/**
	 * Lay it out.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $archival Write it as PDF/A-3b: see {@see Document::archival()}.
	 *
	 * @return Document
	 */
	public function render( bool $archival = false ): Document {
		$pdf   = new Document( $this->size, Orientation::Landscape, margin: self::MARGIN, font_size: 11, leading: 15 );
		$brand = $this->branding;

		if ( $archival ) {
			$pdf->archival();
		}

		$pdf->family( $brand->typeface );

		$this->frame( $pdf );
		$this->mark( $pdf );

		$pdf->move_to( $pdf->height() * 0.68 );
		$this->centred( $pdf, $this->heading, 14, 10, Font::Helvetica, true );
		$pdf->gap( 22 );
		$this->centred( $pdf, $this->name, 40, 24, Font::HelveticaBold );
		$pdf->gap( 14 );
		$this->centred( $pdf, $this->statement, 12, 10, Font::Helvetica, true );
		$pdf->gap( 12 );
		$this->centred( $pdf, $this->title, 24, 15, Font::HelveticaBold );

		$this->foot( $pdf );

		return $pdf;
	}

	/**
	 * Save straight to a file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Destination.
	 *
	 * @return int Bytes written.
	 */
	public function save( string $path ): int {
		return $this->render()->save( $path, $this->metadata() );
	}

	/**
	 * The file's own title and author, for render() and save().
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public function metadata(): array {
		return array(
			'Title'  => $this->heading . ': ' . $this->title,
			'Author' => $this->branding->name,
		);
	}

	/**
	 * The line round it, in the brand's colour.
	 *
	 * @param Document $pdf Target.
	 *
	 * @return void
	 */
	private function frame( Document $pdf ): void {
		$left   = self::FRAME;
		$right  = $pdf->right() + self::MARGIN - self::FRAME;
		$bottom = self::FRAME;
		$top    = $pdf->height() - self::FRAME;
		$ink    = $this->branding->ink();

		$pdf->line( $left, $top, $right, $top, $ink, 1 );
		$pdf->line( $left, $bottom, $right, $bottom, $ink, 1 );
		$pdf->line( $left, $bottom, $left, $top, $ink, 1 );
		$pdf->line( $right, $bottom, $right, $top, $ink, 1 );
	}

	/**
	 * The logo in the middle of the top, or the name where there is none.
	 *
	 * @param Document $pdf Target.
	 *
	 * @return void
	 */
	private function mark( Document $pdf ): void {
		$brand = $this->branding;
		$top   = $pdf->height() - self::FRAME - 34;
		$image = null !== $brand->logo_image ? $pdf->load_image( $brand->logo_image ) : null;

		if ( $image instanceof Image ) {
			$pdf->image( $image, $pdf->left(), $top - self::LOGO, $pdf->content_width(), self::LOGO, Fit::Contain, Align::Center );

			return;
		}

		if ( null !== $brand->logo_path ) {
			$brand->logo( $pdf, $pdf->left() + ( $pdf->content_width() - self::LOGO ) / 2, $top, self::LOGO, $brand->ink() );

			return;
		}

		$pdf->move_to( $top - 12 );
		$this->centred( $pdf, $brand->name, 15, 10, Font::HelveticaBold );
	}

	/**
	 * Words in the middle, as large as they fit on one line, and on more
	 * lines at the smallest size when they do not.
	 *
	 * @param Document $pdf     Target.
	 * @param string   $text    The words.
	 * @param float    $size    Their size when there is room.
	 * @param float    $least   The smallest they go before they wrap.
	 * @param Font     $font    Typeface.
	 * @param bool     $quiet   Whether in the muted colour.
	 *
	 * @return void
	 */
	private function centred( Document $pdf, string $text, float $size, float $least, Font $font, bool $quiet = false ): void {
		$text = trim( $text );
		$wide = $pdf->width( $text, $size, $font );

		if ( $wide > $pdf->content_width() ) {
			$size = max( $least, floor( $size * $pdf->content_width() / $wide * 2 ) / 2 );
		}

		$pdf->block( $text, $pdf->left(), $pdf->content_width(), $size, $font, $quiet ? $this->branding->muted() : $this->branding->ink(), Align::Center, $size * 1.2 );
	}

	/**
	 * The details in columns along the foot.
	 *
	 * @param Document $pdf Target.
	 *
	 * @return void
	 */
	private function foot( Document $pdf ): void {
		$brand   = $this->branding;
		$rule    = self::FRAME + 54;
		$details = array_slice( Rows::pairs( $this->details ), 0, 3 );
		$count   = max( 1, count( $details ) );
		$width   = ( $pdf->content_width() - self::GAP * ( $count - 1 ) ) / $count;

		foreach ( $details as $at => [ $label, $value ] ) {
			$x = $pdf->left() + $at * ( $width + self::GAP );

			$pdf->text_at( $pdf->fit( $value, $width, 11, Font::HelveticaBold ), $x, $rule + 8, 11, Font::HelveticaBold, $brand->ink() );
			$pdf->line( $x, $rule, $x + $width, $rule, $brand->hairline(), 0.5 );
			$pdf->text_at( $pdf->fit( $label, $width, 8.5 ), $x, $rule - 13, 8.5, Font::Helvetica, $brand->muted() );
		}
	}
}
