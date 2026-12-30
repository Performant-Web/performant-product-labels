<?php
/**
 * Turns the picked rows, their counts and the options into the labels to print, page by page.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Labels;

use Performant\ProductLabels\Barcode\Code128;
use Performant\ProductLabels\Barcode\Code39;
use Performant\ProductLabels\Barcode\Ean13;
use Performant\ProductLabels\Barcode\Gs1128;
use Performant\ProductLabels\Barcode\Svg;
use Performant\ProductLabels\Barcode\Upca;
use Performant\ProductLabels\Layouts\Table;

/**
 * Reads through Source and writes nothing (SPEC §6 Must never 1).
 */
final class Builder {

	/** Most labels one row can ask for (SPEC §7). */
	private const MAX_COUNT = 999;

	/** Default label cap, and the highest the filter may set. */
	private const DEFAULT_CAP = 500;
	private const HARD_CAP    = 2000;

	/**
	 * Builds the labels.
	 *
	 * @param array<int,array{id:int,count:int}>                                                           $picks   Picked rows in screen order.
	 * @param array{price:bool,type:string,source:string,check_digit:bool,code39_caps:bool,per_stock:bool} $options Print options.
	 * @param array<string,mixed>                                                                          $layout  A Layouts\Table row.
	 * @return array{pages:array<int,array<int,array<string,string>>>,total:int,printed:int,left_out:int}
	 */
	public static function build( array $picks, array $options, array $layout ): array {
		$counts = array();
		foreach ( $picks as $pick ) {
			$id = (int) $pick['id'];
			if ( ! isset( $counts[ $id ] ) ) {
				$counts[ $id ] = self::clamp( (int) $pick['count'] );
			}
		}

		$cap     = self::cap();
		$total   = 0;
		$labels  = array();
		$printed = 0;
		foreach ( Source::rows( array_keys( $counts ) ) as $row ) {
			$count  = ! empty( $options['per_stock'] )
				? self::clamp( $row['stock'] ?? 1 )
				: ( $counts[ $row['id'] ] ?? $counts[ $row['parent_id'] ] ?? 1 );
			$total += $count;
			$take   = min( $count, $cap - $printed );
			if ( $take > 0 ) {
				$base = self::base_label( $row, $options );
				for ( $i = 0; $i < $take; $i++ ) {
					$labels[] = self::filtered( $base, $row, $options );
				}
				$printed += $take;
			}
		}

		return array(
			'pages'    => array_chunk( $labels, max( 1, Table::cells_per_page( $layout ) ) ),
			'total'    => $total,
			'printed'  => $printed,
			'left_out' => $total - $printed,
		);
	}

	/**
	 * Clamps a count to 1 to 999.
	 *
	 * @param int $count Any integer.
	 */
	private static function clamp( int $count ): int {
		return max( 1, min( self::MAX_COUNT, $count ) );
	}

	/** The label cap after the filter, kept between 1 and 2000. */
	public static function cap(): int {
		return max( 1, min( self::HARD_CAP, (int) apply_filters( 'perflabels_max_labels', self::DEFAULT_CAP ) ) );
	}

	/**
	 * A label before the filter.
	 *
	 * @param array<string,mixed> $row     A Source row.
	 * @param array<string,mixed> $options Print options.
	 * @return array<string,string>
	 */
	private static function base_label( array $row, array $options ): array {
		$barcode = self::barcode( $row, $options );
		return array(
			'name'    => (string) $row['name'],
			'sku'     => (string) $row['sku'],
			'price'   => empty( $options['price'] ) ? '' : (string) $row['price'],
			'svg'     => $barcode['svg'],
			'message' => $barcode['message'],
			'hri'     => $barcode['hri'] ?? '',
		);
	}

	/**
	 * Passes a label through perflabels_label_data; the bars cannot be changed by it (Must never 2).
	 *
	 * @param array<string,string> $label   The built label.
	 * @param array<string,mixed>  $row     A Source row.
	 * @param array<string,mixed>  $options Print options.
	 * @return array<string,string>
	 */
	private static function filtered( array $label, array $row, array $options ): array {
		$result = apply_filters( 'perflabels_label_data', $label, $row, $options );
		if ( ! is_array( $result ) ) {
			return $label;
		}
		$result        = array_merge( $label, array_map( 'strval', array_filter( $result, 'is_scalar' ) ) );
		$result['svg'] = $label['svg'];
		$result['hri'] = $label['hri'];
		return $result;
	}

	/**
	 * The drawn barcode, or the reason there is none.
	 *
	 * @param array<string,mixed> $row     A Source row.
	 * @param array<string,mixed> $options Print options.
	 * @return array{svg:string,message:string,hri?:string}
	 */
	private static function barcode( array $row, array $options ): array {
		$is_sku = 'gtin' !== ( $options['source'] ?? 'sku' );
		$is_128 = ! in_array( $options['type'] ?? 'code128', array( 'ean13', 'upca' ), true );
		$value  = (string) apply_filters( 'perflabels_barcode_source', (string) ( $is_sku ? $row['sku'] : $row['gtin'] ), $row, $options );

		if ( '' === $value ) {
			return array(
				'svg'     => '',
				'message' => $is_sku ? __( 'no SKU', 'performant-product-labels' ) : __( 'no GTIN', 'performant-product-labels' ),
			);
		}

		if ( 'gs1128' === ( $options['type'] ?? '' ) ) {
			return self::gs1128( $value );
		}

		if ( 'code39' === ( $options['type'] ?? '' ) ) {
			if ( ! empty( $options['code39_caps'] ) ) {
				$value = strtoupper( $value );
			}
			$widths = Code39::encode( $value );
			$svg    = null === $widths ? '' : Svg::render( $widths, Code39::QUIET_ZONE, Code39::QUIET_ZONE );
			$text   = $is_sku
				? __( 'Barcode not possible: SKU has characters Code 39 cannot hold', 'performant-product-labels' )
				: __( 'Barcode not possible: GTIN has characters Code 39 cannot hold', 'performant-product-labels' );
		} elseif ( $is_128 ) {
			$widths = Code128::encode( $value );
			$svg    = null === $widths ? '' : Svg::render( $widths, Code128::QUIET_ZONE, Code128::QUIET_ZONE );
			$text   = $is_sku
				? __( 'Barcode not possible: SKU has characters Code 128 cannot hold', 'performant-product-labels' )
				: __( 'Barcode not possible: GTIN has characters Code 128 cannot hold', 'performant-product-labels' );
		} elseif ( 'upca' === ( $options['type'] ?? '' ) ) {
			return self::upca( $value, ! empty( $options['check_digit'] ) );
		} else {
			if ( ! empty( $options['check_digit'] ) && 12 === strlen( $value ) ) {
				$value = Ean13::with_check_digit( $value ) ?? $value;
			}
			$widths = Ean13::encode( $value );
			$svg    = null === $widths ? '' : Svg::render( $widths, Ean13::QUIET_LEFT, Ean13::QUIET_RIGHT );
			$text   = __( 'Barcode not possible: not a valid EAN-13 number', 'performant-product-labels' );
		}

		return array(
			'svg'     => $svg,
			'message' => '' === $svg ? $text : '',
		);
	}

	/**
	 * A UPC-A barcode, or the reason there is none.
	 *
	 * @param string $value     The SKU or GTIN.
	 * @param bool   $check_add Whether to complete an 11-digit number with its check digit.
	 * @return array{svg:string,message:string}
	 */
	private static function upca( string $value, bool $check_add ): array {
		if ( $check_add && 11 === strlen( $value ) ) {
			$value = Upca::with_check_digit( $value ) ?? $value;
		}
		$widths = Upca::encode( $value );
		if ( null !== $widths ) {
			return array(
				'svg'     => Svg::render( $widths, Upca::QUIET_LEFT, Upca::QUIET_RIGHT ),
				'message' => '',
			);
		}
		return array(
			'svg'     => '',
			'message' => 'not_upca' === Upca::problem( $value )
				? __( 'Barcode not possible: not a UPC-A number', 'performant-product-labels' )
				: __( 'Barcode not possible: not a valid UPC-A number', 'performant-product-labels' ),
		);
	}

	/**
	 * A GS1-128 barcode with its (01) text, or the reason there is none.
	 *
	 * @param string $value The SKU or GTIN.
	 * @return array{svg:string,message:string,hri:string}
	 */
	private static function gs1128( string $value ): array {
		$widths = Gs1128::encode( $value );
		if ( null === $widths ) {
			return array(
				'svg'     => '',
				'message' => __( 'Barcode not possible: not a valid GTIN for GS1-128', 'performant-product-labels' ),
				'hri'     => '',
			);
		}
		return array(
			'svg'     => Svg::render( $widths, Gs1128::QUIET_ZONE, Gs1128::QUIET_ZONE ),
			'message' => '',
			'hri'     => Gs1128::text( $value ),
		);
	}
}
