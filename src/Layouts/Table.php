<?php
/**
 * The sheet-size table: page, grid, cell and margins for each label layout, plus the filter that may change it.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Layouts;

/**
 * One table in code (SPEC §9). All lengths are millimetres. Rows added or changed through the
 * perflabels_layouts filter are kept only if they pass is_valid_row(); a bad row is dropped silently.
 */
final class Table {

	/** The layout used when the user has not picked one: the first A4 row. */
	public const DEFAULT = 'a4-3x8';

	/** Tolerance when comparing a grid against its page, in millimetres. */
	private const FIT_TOLERANCE = 0.01;

	/** Fields every row must carry, with the type each must have. */
	private const FIELD_TYPES = array(
		'id'          => 'string',
		'label'       => 'string',
		'page_w'      => 'length',
		'page_h'      => 'length',
		'cols'        => 'count',
		'rows'        => 'count',
		'cell_w'      => 'length',
		'cell_h'      => 'length',
		'margin_top'  => 'gap',
		'margin_left' => 'gap',
		'gap_x'       => 'gap',
		'gap_y'       => 'gap',
		'roll'        => 'bool',
	);

	/**
	 * Every row of the table, keyed by id, after the filter and validation.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		$rows = apply_filters( 'perflabels_layouts', self::with_custom() );
		if ( ! is_array( $rows ) ) {
			return self::built_in_keyed();
		}

		$valid = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && self::is_valid_row( $row ) ) {
				$valid[ $row['id'] ] = self::normalise( $row );
			}
		}

		return $valid ? $valid : self::built_in_keyed();
	}

	/**
	 * How many rows the perflabels_layouts filter returned that were dropped as invalid (or duplicates).
	 * Zero when the filter returned something that is not a list.
	 */
	public static function ignored_count(): int {
		$rows = apply_filters( 'perflabels_layouts', self::with_custom() );
		return is_array( $rows ) ? max( 0, count( $rows ) - count( self::all() ) ) : 0;
	}

	/**
	 * One row by id.
	 *
	 * @param string $id Row id, e.g. 'a4-3x8'.
	 * @return array<string, mixed>|null Null if no row has that id.
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * How many labels fit on one page of a row.
	 *
	 * @param array<string, mixed> $row A row from all() or get().
	 * @return int Columns times rows.
	 */
	public static function cells_per_page( array $row ): int {
		return (int) $row['cols'] * (int) $row['rows'];
	}

	/**
	 * Whether a row has every field with the right type, and its grid fits its page.
	 *
	 * @param array<string, mixed> $row A candidate row.
	 * @return bool
	 */
	public static function is_valid_row( array $row ): bool {
		foreach ( self::FIELD_TYPES as $field => $type ) {
			if ( ! array_key_exists( $field, $row ) || ! self::has_type( $row[ $field ], $type ) ) {
				return false;
			}
		}
		if ( '' === $row['id'] || $row['cols'] < 1 || $row['rows'] < 1 ) {
			return false;
		}
		if ( $row['page_w'] <= 0 || $row['page_h'] <= 0 || $row['cell_w'] <= 0 || $row['cell_h'] <= 0 ) {
			return false;
		}

		return self::fits( $row['margin_left'], $row['cols'], $row['cell_w'], $row['gap_x'], $row['page_w'] )
			&& self::fits( $row['margin_top'], $row['rows'], $row['cell_h'], $row['gap_y'], $row['page_h'] );
	}

	/**
	 * Whether one axis of the grid (leading margin, cells and gaps) fits inside the page.
	 *
	 * @param float $margin Leading margin.
	 * @param int   $count  Cells along the axis.
	 * @param float $cell   Cell size.
	 * @param float $gap    Gap between cells.
	 * @param float $page   Page size.
	 * @return bool
	 */
	private static function fits( float $margin, int $count, float $cell, float $gap, float $page ): bool {
		$used = $margin + $count * $cell + ( $count - 1 ) * $gap;
		return $used <= $page + self::FIT_TOLERANCE;
	}

	/**
	 * Checks one field's type. Lengths must be positive, which is_valid_row checks; gaps may be zero.
	 *
	 * @param mixed  $value The field's value.
	 * @param string $type  One of string, length, count, gap, bool.
	 * @return bool
	 */
	private static function has_type( $value, string $type ): bool {
		switch ( $type ) {
			case 'string':
				return is_string( $value );
			case 'bool':
				return is_bool( $value );
			case 'count':
				return is_int( $value );
			case 'length':
				return is_int( $value ) || is_float( $value );
			case 'gap':
				return ( is_int( $value ) || is_float( $value ) ) && $value >= 0;
		}
		return false;
	}

	/**
	 * Casts a validated row to the types the rest of the plugin expects.
	 *
	 * @param array<string, mixed> $row A row that passed is_valid_row().
	 * @return array<string, mixed>
	 */
	private static function normalise( array $row ): array {
		$out = array();
		foreach ( self::FIELD_TYPES as $field => $type ) {
			$value         = $row[ $field ];
			$out[ $field ] = match ( $type ) {
				'length', 'gap' => (float) $value,
				'count'         => (int) $value,
				default         => $value,
			};
		}
		return $out;
	}

	/**
	 * Built-in rows followed by the owner's custom rows, in creation order.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function with_custom(): array {
		return array_merge( self::built_in(), Custom::rows() );
	}

	/**
	 * The eight built-in rows, in the order SPEC §9 lists them, keyed by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function built_in_keyed(): array {
		$keyed = array();
		foreach ( self::built_in() as $row ) {
			$keyed[ $row['id'] ] = $row;
		}
		return $keyed;
	}

	/**
	 * The built-in rows. Margins and gaps are centred grids with zero gap, not yet checked against
	 * the makers' templates (unverified; SPEC §15 item 3). The physical check stays manual before release.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function built_in(): array {
		return array(
			// Unverified: A4 3 × 8, centred. Sheet maker template not yet read.
			array(
				'id'          => 'a4-3x8',
				'label'       => __( 'A4, 3 × 8 (63.5 × 34.3 mm)', 'performant-product-labels' ),
				'page_w'      => 210.0,
				'page_h'      => 297.0,
				'cols'        => 3,
				'rows'        => 8,
				'cell_w'      => 63.5,
				'cell_h'      => 34.3,
				'margin_top'  => ( 297.0 - 8 * 34.3 ) / 2,
				'margin_left' => ( 210.0 - 3 * 63.5 ) / 2,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => false,
			),
			// Unverified: A4 2 × 7, centred.
			array(
				'id'          => 'a4-2x7',
				'label'       => __( 'A4, 2 × 7 (99.1 × 38.1 mm)', 'performant-product-labels' ),
				'page_w'      => 210.0,
				'page_h'      => 297.0,
				'cols'        => 2,
				'rows'        => 7,
				'cell_w'      => 99.1,
				'cell_h'      => 38.1,
				'margin_top'  => ( 297.0 - 7 * 38.1 ) / 2,
				'margin_left' => ( 210.0 - 2 * 99.1 ) / 2,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => false,
			),
			// Unverified: A4 4 × 11, centred.
			array(
				'id'          => 'a4-4x11',
				'label'       => __( 'A4, 4 × 11 (48.5 × 25.4 mm)', 'performant-product-labels' ),
				'page_w'      => 210.0,
				'page_h'      => 297.0,
				'cols'        => 4,
				'rows'        => 11,
				'cell_w'      => 48.5,
				'cell_h'      => 25.4,
				'margin_top'  => ( 297.0 - 11 * 25.4 ) / 2,
				'margin_left' => ( 210.0 - 4 * 48.5 ) / 2,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => false,
			),
			// Unverified: US Letter 3 × 10, centred.
			array(
				'id'          => 'letter-3x10',
				'label'       => __( 'US Letter, 3 × 10 (66.7 × 25.4 mm)', 'performant-product-labels' ),
				'page_w'      => 215.9,
				'page_h'      => 279.4,
				'cols'        => 3,
				'rows'        => 10,
				'cell_w'      => 66.7,
				'cell_h'      => 25.4,
				'margin_top'  => ( 279.4 - 10 * 25.4 ) / 2,
				'margin_left' => ( 215.9 - 3 * 66.7 ) / 2,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => false,
			),
			// Unverified: US Letter 2 × 5, centred.
			array(
				'id'          => 'letter-2x5',
				'label'       => __( 'US Letter, 2 × 5 (101.6 × 50.8 mm)', 'performant-product-labels' ),
				'page_w'      => 215.9,
				'page_h'      => 279.4,
				'cols'        => 2,
				'rows'        => 5,
				'cell_w'      => 101.6,
				'cell_h'      => 50.8,
				'margin_top'  => ( 279.4 - 5 * 50.8 ) / 2,
				'margin_left' => ( 215.9 - 2 * 101.6 ) / 2,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => false,
			),
			// Thermal roll: one label per page. Cell is the page; no margins or gaps.
			array(
				'id'          => 'roll-50x25',
				'label'       => __( 'Roll, 50 × 25 mm (one label per page)', 'performant-product-labels' ),
				'page_w'      => 50.0,
				'page_h'      => 25.0,
				'cols'        => 1,
				'rows'        => 1,
				'cell_w'      => 50.0,
				'cell_h'      => 25.0,
				'margin_top'  => 0.0,
				'margin_left' => 0.0,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => true,
			),
			// Starting values (SPEC §15 item 6); not checked against a maker's published roll size.
			array(
				'id'          => 'roll-40x30',
				'label'       => __( 'Roll, 40 × 30 mm (one label per page)', 'performant-product-labels' ),
				'page_w'      => 40.0,
				'page_h'      => 30.0,
				'cols'        => 1,
				'rows'        => 1,
				'cell_w'      => 40.0,
				'cell_h'      => 30.0,
				'margin_top'  => 0.0,
				'margin_left' => 0.0,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => true,
			),
			array(
				'id'          => 'roll-100x50',
				'label'       => __( 'Roll, 100 × 50 mm (one label per page)', 'performant-product-labels' ),
				'page_w'      => 100.0,
				'page_h'      => 50.0,
				'cols'        => 1,
				'rows'        => 1,
				'cell_w'      => 100.0,
				'cell_h'      => 50.0,
				'margin_top'  => 0.0,
				'margin_left' => 0.0,
				'gap_x'       => 0.0,
				'gap_y'       => 0.0,
				'roll'        => true,
			),
		);
	}
}
