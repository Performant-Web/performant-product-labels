<?php
/**
 * Bar widths in, one inline SVG string out: a row of black rectangles on a quiet zone.
 *
 * The markup is built from integers only, never from user text (SPEC §13), so the output has no
 * text, style, script or external reference. Size comes from the print page's CSS, not from here.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Barcode;

/**
 * Draws element widths as SVG; the caller owns the encoding (Code128, Ean13).
 */
final class Svg {

	/** Bar height in the viewBox's module units; the print page scales the whole SVG. */
	private const HEIGHT = 60;

	/**
	 * Inline SVG for a bar list, or '' when the input is not drawable.
	 *
	 * @param int[] $widths Element widths in modules, starting with a bar; bars are the even indexes.
	 * @param int   $quiet_left Empty modules before the first bar.
	 * @param int   $quiet_right Empty modules after the last bar.
	 * @return string
	 */
	public static function render( array $widths, int $quiet_left, int $quiet_right ): string {
		if ( ! self::is_drawable( $widths, $quiet_left, $quiet_right ) ) {
			return '';
		}

		$total = $quiet_left + array_sum( $widths ) + $quiet_right;

		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" preserveAspectRatio="none" shape-rendering="crispEdges" aria-hidden="true" focusable="false">%3$s</svg>',
			$total,
			self::HEIGHT,
			self::bars( $widths, $quiet_left )
		);
	}

	/**
	 * Rectangles for the bar elements, each one starting where the previous element ended.
	 *
	 * @param int[] $widths Element widths, re-indexed from 0.
	 * @param int   $quiet_left Where the first element starts.
	 * @return string
	 */
	private static function bars( array $widths, int $quiet_left ): string {
		$markup = '';
		$x      = $quiet_left;
		foreach ( $widths as $index => $width ) {
			if ( 0 === $index % 2 ) {
				$markup .= sprintf( '<rect x="%d" y="0" width="%d" height="%d"/>', $x, $width, self::HEIGHT );
			}
			$x += $width;
		}
		return $markup;
	}

	/**
	 * Whether every number is a whole module count the drawing can use.
	 *
	 * @param array<int, mixed> $widths      Element widths to check.
	 * @param int               $quiet_left  Left quiet zone.
	 * @param int               $quiet_right Right quiet zone.
	 * @return bool
	 */
	private static function is_drawable( array $widths, int $quiet_left, int $quiet_right ): bool {
		if ( array() === $widths || $quiet_left < 0 || $quiet_right < 0 ) {
			return false;
		}
		foreach ( $widths as $width ) {
			if ( ! is_int( $width ) || $width < 1 ) {
				return false;
			}
		}
		return true;
	}
}
