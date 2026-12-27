<?php
/**
 * Tests for readme.txt: the search phrases (SPEC §5), the sheet sizes, the names it quotes and the claims it must not make.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Tests;

use Performant\ProductLabels\Layouts\Table;
use WP_UnitTestCase;

/**
 * The readme is the public face of the plugin on wordpress.org; these checks keep it in step with the code.
 */
class ReadmeTest extends WP_UnitTestCase {

	/** The readme's text. */
	private function readme(): string {
		$text = file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertIsString( $text );
		return $text;
	}

	/** Every PHP file under src/, joined, for checking the names the readme quotes. */
	private function source(): string {
		$text  = '';
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src' ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$text .= file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}
		}
		return $text;
	}

	public function test_has_the_sections_wordpress_org_reads() {
		$readme = $this->readme();
		foreach ( array( '== Description ==', '== Installation ==', '== Frequently Asked Questions ==', '== Changelog ==' ) as $heading ) {
			$this->assertStringContainsString( $heading, $readme );
		}
	}

	public function test_first_description_line_says_barcode_labels() {
		$after = explode( '== Description ==', $this->readme(), 2 )[1];
		$first = trim( strtok( ltrim( $after ), "\n" ) );
		$this->assertStringContainsString( 'barcode labels', strtolower( $first ) );
	}

	public function test_each_search_phrase_appears_once() {
		$readme = strtolower( $this->readme() );
		foreach ( array( 'barcode labels for woocommerce', 'woocommerce barcode generator', 'product label printing', 'shelf labels', 'sku barcode' ) as $phrase ) {
			$this->assertSame( 1, substr_count( $readme, $phrase ), "Phrase '{$phrase}' should appear exactly once." );
		}
	}

	public function test_every_sheet_size_is_listed() {
		$readme = $this->readme();
		foreach ( Table::all() as $row ) {
			$this->assertStringContainsString( $row['label'], $readme, "Sheet size {$row['id']} is missing from the readme." );
		}
	}

	public function test_quoted_names_exist_in_the_source() {
		$source = $this->source();
		foreach ( array( 'Print labels', 'Calibration page', 'Add the check digit', 'Copy diagnostics', 'Keep print settings when the plugin is deleted' ) as $name ) {
			$this->assertStringContainsString( $name, $this->readme(), "The readme should quote '{$name}'." );
			$this->assertStringContainsString( $name, $source, "'{$name}' is quoted in the readme but not in src/." );
		}
	}

	public function test_makes_no_unverified_claims() {
		$readme = strtolower( $this->readme() );
		$this->assertStringNotContainsString( 'gdpr compliant', $readme );
		$this->assertStringNotContainsString( 'in development', $readme );
	}
}
