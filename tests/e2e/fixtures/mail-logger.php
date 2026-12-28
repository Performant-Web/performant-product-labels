<?php
/**
 * Test-only mail logger (QUALITY §3 `no-email.spec`, SPEC §13): the Activity Log pilot's fixture, adapted.
 * tests/ never ships (.distignore).
 *
 * tests/e2e/org/no-email.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it, and its log, afterwards. It doesn't send anything: on `pre_wp_mail` it notes each
 * call's subject, its recipient count and every PHP file on the call stack (relative to wp-content),
 * then short-circuits wp_mail() so no mail leaves the test site. One JSON object per line in
 * wp-content/perflabels-mail.jsonl.
 *
 * @package Performant\ProductLabels
 */

add_filter(
	'pre_wp_mail',
	static function ( $preempt, $atts ) {
		$to      = isset( $atts['to'] ) ? (array) $atts['to'] : array();
		$callers = array();
		$content = wp_normalize_path( WP_CONTENT_DIR ) . '/';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- naming the caller is this logger's job.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			$file = wp_normalize_path( (string) ( $frame['file'] ?? '' ) );
			if ( '' === $file || __FILE__ === $frame['file'] ) {
				continue;
			}
			$callers[] = str_starts_with( $file, $content ) ? substr( $file, strlen( $content ) ) : $file;
		}
		$line = array(
			'subject'    => (string) ( $atts['subject'] ?? '' ),
			'recipients' => count( $to ),
			'callers'    => array_values( array_unique( $callers ) ),
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only log.
		file_put_contents( WP_CONTENT_DIR . '/perflabels-mail.jsonl', wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );
		return true;
	},
	PHP_INT_MAX,
	2
);
