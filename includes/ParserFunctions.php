<?php

namespace MediaWiki\Extension\Variables;

use Parser;
use PPFrame;
use PPNode;

class ParserFunctions {

	/**
	 * Handle {{#var:key|definition|label=...|display=off}}
	 *
	 * Called with SFH_OBJECT_ARGS so we receive unexpanded PPNode arguments.
	 * This lets us:
	 * - Extract named params (label=, display=) from the preprocessor tree
	 * - Expand wikitext content through the frame for proper parsing
	 * - Avoid double-expansion issues
	 *
	 * Behavior:
	 * - With definition: defines the variable and displays the label inline
	 *   (unless display=off, in which case nothing is rendered inline)
	 * - Without definition: reference-only, displays the label inline.
	 *   If no prior definition exists, adds a tracking category.
	 *
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @param PPNode[] $args
	 * @return array Parser function return (HTML string + flags)
	 */
	public static function handleVar(
		Parser $parser,
		PPFrame $frame,
		array $args
	): array {
		$output = $parser->getOutput();

		// Parse arguments: first positional is key, second is definition,
		// then named params label= and display=.
		$key = isset( $args[0] ) ? trim( $frame->expand( $args[0] ) ) : '';
		if ( $key === '' ) {
			return [ self::error( 'variables-error-no-key' ), 'noparse' => false ];
		}

		// Separate named and positional args from $args[1] onward.
		$positional = [];
		$named = [];
		for ( $i = 1; $i < count( $args ); $i++ ) {
			$text = $frame->expand( $args[$i] );
			// Check for named parameter (key=value).
			// We need to look at the raw node to detect = properly,
			// since frame->expand() may have already resolved it.
			$parts = explode( '=', $text, 2 );
			$paramName = trim( $parts[0] );
			if (
				count( $parts ) === 2 &&
				in_array( $paramName, [ 'label', 'display' ], true )
			) {
				$named[$paramName] = trim( $parts[1] );
			} else {
				$positional[] = $text;
			}
		}

		$definition = $positional[0] ?? null;

		// Normalize optional params: blank/whitespace-only treated as absent.
		// This ensures wrapper templates that always pass |label=|display=
		// behave identically to omitting those params entirely.
		$label = self::normalizeOptional( $named['label'] ?? null );
		$display = self::normalizeOptional( $named['display'] ?? null );
		$defaultLabel = htmlspecialchars( $key, ENT_NOQUOTES );
		$hideInline = self::isDisplayOff( $display );

		$warning = '';

		// If a definition is provided, register it.
		if ( $definition !== null && $definition !== '' ) {
			$ok = VariableStore::define( $output, $key, $definition, $label ?? $defaultLabel );
			if ( !$ok ) {
				// Redefinition conflict — first definition wins.
				$parser->addTrackingCategory( 'variables-redefined-category' );
				$warning = '<span class="mw-variables-warning">'
					. wfMessage( 'variables-warning-redefined', $key )
						->inContentLanguage()->parse()
					. '</span>';
			}
		} else {
			// Reference only — no definition provided.
			if ( VariableStore::get( $output, $key ) === null ) {
				$parser->addTrackingCategory( 'variables-undefined-category' );
			}
		}

		// If this call provides an explicit label and the stored one is
		// still the default, adopt it.
		if ( $label !== null ) {
			VariableStore::adoptLabel( $output, $key, $label );
		}

		// Resolve display label: stored label > explicit label > default.
		$stored = VariableStore::get( $output, $key );
		$displayLabel = $stored['label'] ?? $label ?? $defaultLabel;

		if ( $hideInline ) {
			// Even when hidden, redefinition warnings must still be shown.
			return [ $warning, 'noparse' => true, 'isHTML' => true ];
		}

		return [ self::inlineRef( $key, $displayLabel ) . $warning,
			'noparse' => true, 'isHTML' => true ];
	}

	/**
	 * Handle {{#showvars:}}
	 *
	 * Renders all defined variables as an HTML list. The definition content
	 * is returned as wikitext (noparse=false) so that <math> and other tags
	 * within definitions get parsed by the parser in the normal flow.
	 *
	 * @param Parser $parser
	 * @param PPFrame $frame
	 * @param PPNode[] $args
	 * @return array Parser function return
	 */
	public static function handleShowVars(
		Parser $parser,
		PPFrame $frame,
		array $args
	): array {
		$output = $parser->getOutput();
		$vars = VariableStore::getAll( $output );

		if ( count( $vars ) === 0 ) {
			return [ '', 'noparse' => true, 'isHTML' => true ];
		}

		// Build wikitext list. Definitions are stored as wikitext (they
		// were expanded through the frame when #var was called, so <math>
		// tags are present as literal wikitext). We return the whole block
		// with noparse=false so the parser processes the definitions.
		$items = [];
		foreach ( $vars as $key => $entry ) {
			$label = $entry['label'];
			$definition = $entry['definition'];
			// Use raw HTML for the label (which may contain <sub> etc.)
			// and wikitext for the definition (which may contain <math> etc.)
			// We build a hybrid: the <li> and <b> are HTML, the definition
			// is wikitext that the parser will process.
			$id = 'mw-variables-def-' . htmlspecialchars( $key, ENT_QUOTES );
			$items[] = '<li id="' . $id . '"><b>' . $label . '</b> = ' . $definition . '</li>';
		}

		$html = '<ul class="mw-variables-list">' . "\n"
			. implode( "\n", $items ) . "\n"
			. '</ul>';

		// noparse=false: the definition wikitext (including <math>) gets parsed.
		// isHTML is not set so the parser processes the output as wikitext.
		return [ $html, 'noparse' => false ];
	}

	/**
	 * Build the inline HTML for a variable reference link.
	 */
	private static function inlineRef( string $key, string $label ): string {
		$anchor = '#mw-variables-def-' . htmlspecialchars( $key, ENT_QUOTES );
		return '<span class="mw-variables-ref"><a href="' . $anchor . '">' . $label . '</a></span>';
	}

	/**
	 * Normalize an optional string parameter.
	 * Blank or whitespace-only values are treated as absent (null).
	 */
	private static function normalizeOptional( ?string $value ): ?string {
		if ( $value === null ) {
			return null;
		}
		$trimmed = trim( $value );
		return $trimmed === '' ? null : $trimmed;
	}

	/**
	 * Check whether a display parameter means "hide inline output".
	 * Recognizes off/no/false/0 (case-insensitive). Anything else
	 * (including null/blank) means normal display.
	 */
	private static function isDisplayOff( ?string $display ): bool {
		return $display !== null
			&& in_array( strtolower( $display ), [ 'off', 'no', 'false', '0' ], true );
	}

	/**
	 * Format an error message.
	 */
	private static function error( string $msgKey ): string {
		return '<strong class="error">'
			. wfMessage( $msgKey )->inContentLanguage()->escaped()
			. '</strong>';
	}
}
