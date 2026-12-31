<?php
/**
 * Owner-made sheet sizes: stored, validated and merged into the layout table.
 *
 * @package Performant\ProductLabels
 */

namespace Performant\ProductLabels\Layouts;

/**
 * Stores custom rows in the non-autoloaded option perflabels_custom_layouts (SPEC §9). Ids are custom-<n>.
 */
final class Custom {

	/** Option name. */
	public const OPTION = 'perflabels_custom_layouts';

	/** Most custom rows kept. */
	private const MAX_ROWS = 20;

	/** Length inputs (millimetres) that are rounded to 0.1 mm. */
	private const LENGTHS = array( 'page_w', 'page_h', 'cell_w', 'cell_h', 'margin_top', 'margin_left', 'gap_x', 'gap_y' );

	/**
	 * Stored rows that pass validation, in creation order. A broken row is skipped.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function rows(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) && self::is_custom_id( $row['id'] ) && Table::is_valid_row( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Adds a row (empty $id) or replaces an existing custom row in place.
	 *
	 * @param array<string, mixed> $raw Form values.
	 * @param string               $id  Custom id to replace, or empty to add.
	 * @return array{ok:bool,id:string,error:string}
	 */
	public static function save( array $raw, string $id = '' ): array {
		// rows() drops a broken stored row, so a save rewrites the option without it and its number can be reused.
		$stored = self::rows();
		$index  = null;
		if ( '' !== $id ) {
			foreach ( $stored as $i => $row ) {
				if ( $row['id'] === $id ) {
					$index = $i;
				}
			}
			if ( null === $index ) {
				return self::result( false, '', 'unknown' );
			}
		} elseif ( count( $stored ) >= self::MAX_ROWS ) {
			return self::result( false, '', 'full' );
		}

		$row = self::clean( $raw, '' === $id ? self::next_id( $stored ) : $id );
		if ( null === $row ) {
			return self::result( false, '', 'invalid' );
		}

		if ( null === $index ) {
			$stored[] = $row;
		} else {
			$stored[ $index ] = $row;
		}
		self::write( $stored );
		return self::result( true, $row['id'], '' );
	}

	/**
	 * Deletes a custom row; the last delete removes the option.
	 *
	 * @param string $id Custom id.
	 * @return bool Whether a row was deleted.
	 */
	public static function delete( string $id ): bool {
		if ( ! self::is_custom_id( $id ) ) {
			return false;
		}
		$stored = self::rows();
		$kept   = array_values(
			array_filter(
				$stored,
				static fn( array $row ): bool => $row['id'] !== $id
			)
		);
		if ( count( $kept ) === count( $stored ) ) {
			return false;
		}
		self::write( $kept );
		return true;
	}

	/**
	 * Whether an id has the custom-<n> form.
	 *
	 * @param string $id Row id.
	 * @return bool
	 */
	private static function is_custom_id( string $id ): bool {
		return 1 === preg_match( '/^custom-[1-9][0-9]*$/', $id );
	}

	/**
	 * The next id: highest existing number plus one.
	 *
	 * @param list<array<string, mixed>> $stored Stored rows.
	 * @return string
	 */
	private static function next_id( array $stored ): string {
		$max = 0;
		foreach ( $stored as $row ) {
			$max = max( $max, (int) substr( $row['id'], 7 ) );
		}
		return 'custom-' . ( $max + 1 );
	}

	/**
	 * Turns form values into a valid row, or null.
	 *
	 * @param array<string, mixed> $raw Form values.
	 * @param string               $id  Id to give the row.
	 * @return array<string, mixed>|null
	 */
	private static function clean( array $raw, string $id ): ?array {
		$label = is_string( $raw['label'] ?? null ) ? sanitize_text_field( $raw['label'] ) : '';
		$len   = mb_strlen( $label );
		$cols  = self::whole( $raw['cols'] ?? null );
		$rows  = self::whole( $raw['rows'] ?? null );
		if ( $len < 1 || $len > 60 || null === $cols || null === $rows || $cols < 1 || $cols > 50 || $rows < 1 || $rows > 50 ) {
			return null;
		}

		$row = array(
			'id'    => $id,
			'label' => $label,
		);
		foreach ( self::LENGTHS as $field ) {
			$value = self::length( $raw[ $field ] ?? null );
			if ( null === $value ) {
				return null;
			}
			$row[ $field ] = $value;
		}
		$row['cols'] = $cols;
		$row['rows'] = $rows;
		$row['roll'] = 1 === $cols * $rows;

		$in_range = $row['page_w'] >= 10 && $row['page_w'] <= 1000 && $row['page_h'] >= 10 && $row['page_h'] <= 1000;
		if ( ! $in_range || $row['cell_w'] <= 0 || $row['cell_h'] <= 0 ) {
			return null;
		}

		$ordered = array();
		foreach ( array( 'id', 'label', 'page_w', 'page_h', 'cols', 'rows', 'cell_w', 'cell_h', 'margin_top', 'margin_left', 'gap_x', 'gap_y', 'roll' ) as $field ) {
			$ordered[ $field ] = $row[ $field ];
		}
		return Table::is_valid_row( $ordered ) ? $ordered : null;
	}

	/**
	 * A whole number from form input, or null.
	 *
	 * @param mixed $raw Input.
	 * @return int|null
	 */
	private static function whole( $raw ): ?int {
		if ( is_int( $raw ) ) {
			return $raw;
		}
		if ( is_string( $raw ) && 1 === preg_match( '/^\s*[0-9]+\s*$/', $raw ) ) {
			return (int) $raw;
		}
		return null;
	}

	/**
	 * A length in mm from form input (comma decimals accepted), rounded to 0.1 mm, or null.
	 *
	 * @param mixed $raw Input.
	 * @return float|null
	 */
	private static function length( $raw ): ?float {
		if ( ! is_scalar( $raw ) || is_bool( $raw ) ) {
			return null;
		}
		$text = str_replace( ',', '.', trim( (string) $raw ) );
		return is_numeric( $text ) ? round( (float) $text, 1 ) : null;
	}

	/**
	 * Stores the list without autoload, or removes the option when empty.
	 *
	 * @param list<array<string, mixed>> $rows Rows to keep.
	 */
	private static function write( array $rows ): void {
		if ( ! $rows ) {
			delete_option( self::OPTION );
		} elseif ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $rows, '', false );
		} else {
			update_option( self::OPTION, $rows, false );
		}
	}

	/**
	 * Shapes a save() result.
	 *
	 * @param bool   $ok    Success.
	 * @param string $id    Row id.
	 * @param string $error Error code.
	 * @return array{ok:bool,id:string,error:string}
	 */
	private static function result( bool $ok, string $id, string $error ): array {
		return array(
			'ok'    => $ok,
			'id'    => $id,
			'error' => $error,
		);
	}
}
