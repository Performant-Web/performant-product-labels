<?php
/**
 * Test-only: makes WordPress render right-to-left, as core's RTL Tester plugin does (no RTL locale ships
 * in the dev image). Copied into the tests site's mu-plugins by tests/e2e/org/admin-visual.spec.ts for
 * its right-to-left half and removed after it.
 *
 * @package Performant\ProductLabels
 */

add_action(
	'init',
	static function (): void {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
	}
);
