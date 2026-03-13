<?php

namespace MediaWiki\Extension\Variables;

use Parser;

class Hooks {

	/**
	 * Register parser functions on parser init.
	 *
	 * Uses SFH_OBJECT_ARGS for #var so we get a PPFrame and can handle
	 * named parameters (label=, display=) cleanly via the preprocessor.
	 */
	public static function onParserFirstCallInit( Parser $parser ): void {
		$parser->setFunctionHook(
			'mathvar',
			[ ParserFunctions::class, 'handleVar' ],
			Parser::SFH_OBJECT_ARGS
		);
		$parser->setFunctionHook(
			'showmathvars',
			[ ParserFunctions::class, 'handleShowVars' ],
			Parser::SFH_OBJECT_ARGS
		);
	}
}
