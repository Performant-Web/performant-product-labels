<?php
/**
 * Test-only German translation (the org textdomain spec, #80): one string, so the spec can see
 * whether the plugin's text domain loads in a non-English locale. Copied into the tests site's
 * wp-content/languages/plugins/ by tests/e2e/org/textdomain.spec.ts and removed after it. Never shipped (.distignore).
 *
 * WordPress 7.2 reads 'messages' (original => translation); older releases read 'locale_data'. Both are here.
 *
 * @package Performant\ProductLabels
 */

return array(
	'translation-revision-date' => '2026-01-01 00:00+0000',
	'generator'                 => 'performant-product-labels test fixture',
	'domain'                    => 'performant-product-labels',
	'messages'                  => array(
		'Print labels' => 'Etiketten drucken',
	),
	'locale_data'               => array(
		'performant-product-labels' => array(
			''             => array(
				'Plural-Forms' => 'nplurals=2; plural=(n != 1);',
				'lang'         => 'de_DE',
			),
			'Print labels' => array( 'Etiketten drucken' ),
		),
	),
);
