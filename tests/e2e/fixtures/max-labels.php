<?php
/**
 * Test-only: caps one print at 5 labels, for tests/e2e/accuracy.spec.ts. Copied into the tests site's
 * mu-plugins by that spec and removed after it.
 *
 * @package Performant\ProductLabels
 */

add_filter( 'perflabels_max_labels', static fn() => 5 );
