<?php

/**
 * Magic word definitions for the Variables extension.
 *
 * Maps internal magic word IDs to the parser function names that editors use.
 * We use 'wikivar' and 'showvars' as internal IDs to avoid conflicts with
 * MediaWiki's built-in 'var' magic word.
 */

$magicWords = [];

$magicWords['en'] = [
	// Internal ID => [ case-sensitive flag, ...synonyms ]
	'mathvar' => [ 0, 'mathvar' ],
	'showmathvars' => [ 0, 'showmathvars' ],
];
