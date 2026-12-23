<?php
/**
 * The certificate: one page whatever is on it, and nothing cut short.
 *
 * @package SugarCommerce\Pdf
 */

declare( strict_types=1 );

namespace SugarCommerce\Pdf\Tests\Templates;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Pdf\Models\Templates\Branding;
use SugarCommerce\Pdf\Templates\Certificate;
use SugarCommerce\Pdf\Tests\Support\Fixtures;

final class CertificateTest extends TestCase {

	public function test_it_says_who_what_and_when(): void {
		$drawn = Fixtures::certificate()->render()->drawn_text();

		foreach ( array( 'Certificate of completion', 'Ada Lovelace', 'has completed', 'Mixing from scratch', '18 November 2026', 'Date finished' ) as $words ) {
			$this->assertContains( $words, $drawn );
		}
	}

	public function test_a_long_name_and_title_are_whole_and_on_one_page(): void {
		$name  = 'Maximiliana Alexandra Theodora Wolfeschlegelsteinhausenbergerdorff of Lower Saxony and Bremen';
		$title = str_repeat( 'Mixing and mastering electronic music in a spare bedroom ', 4 );
		$pdf   = Fixtures::certificate( $name, $title )->render();
		$drawn = implode( ' ', $pdf->drawn_text() );

		$this->assertSame( 1, $pdf->page_count() );
		$this->assertStringContainsString( $name, $drawn );
		$this->assertStringContainsString( trim( $title ), $drawn );
	}

	public function test_the_name_stands_in_for_a_logo(): void {
		$with    = Fixtures::certificate()->render()->drawn_text();
		$without = ( new Certificate( new Branding( 'Northwind Audio' ), 'Certificate', 'Ada', 'has completed', 'Mixing' ) )->render()->drawn_text();

		$this->assertNotContains( 'Northwind Audio', array_slice( $with, 0, 1 ) );
		$this->assertSame( 'Northwind Audio', $without[0] );
	}

	public function test_a_name_in_another_alphabet_prints_as_written(): void {
		$pdf = Fixtures::certificate( 'Ярослав Ковальчук' )->render();

		$this->assertSame( array(), $pdf->substitutions() );
		$this->assertContains( 'Ярослав Ковальчук', $pdf->drawn_text() );
	}

	public function test_the_file_says_what_it_is(): void {
		$this->assertSame(
			array(
				'Title'  => 'Certificate of completion: Mixing from scratch',
				'Author' => Fixtures::branding()->name,
			),
			Fixtures::certificate()->metadata()
		);
	}
}
