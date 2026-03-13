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
		$label = $named['label'] ?? htmlspecialchars( $key, ENT_NOQUOTES );
		$display = strtolower( $named['display'] ?? 'on' );

		// If a definition is provided, register it.
		if ( $definition !== null && $definition !== '' ) {
			$ok = VariableStore::define( $output, $key, $definition, $label );
			if ( !$ok ) {
				// Redefinition with a different value — emit warning and
				// add tracking category. First definition wins.
				$parser->addTrackingCategory( 'variables-redefined-category' );
				$warning = '<span class="mw-variables-warning">'
					. wfMessage( 'variables-warning-redefined', $key )
						->inContentLanguage()->parse()
					. '</span>';
				// Still show inline label (of the first definition) plus warning.
				$existing = VariableStore::get( $output, $key );
				$label = $existing['label'] ?? $label;
				if ( $display === 'off' ) {
					return [ $warning, 'noparse' => true, 'isHTML' => true ];
				}
				$anchor = '#mw-variables-def-' . htmlspecialchars( $key, ENT_QUOTES );
				$inline = '<span class="mw-variables-ref"><a href="' . $anchor . '">' . $label . '</a></span>' . $warning;
				return [ $inline, 'noparse' => true, 'isHTML' => true ];
			}
		} else {
			// Reference only — no definition provided.
			$existing = VariableStore::get( $output, $key );
			if ( $existing !== null ) {
				$label = $existing['label'];
			} else {
				// Undefined variable reference — tracking category.
				$parser->addTrackingCategory( 'variables-undefined-category' );
			}
		}

		if ( $display === 'off' ) {
			return [ '', 'noparse' => true, 'isHTML' => true ];
		}

		$anchor = '#mw-variables-def-' . htmlspecialchars( $key, ENT_QUOTES );
		$inline = '<span class="mw-variables-ref"><a href="' . $anchor . '">' . $label . '</a></span>';
		return [ $inline, 'noparse' => true, 'isHTML' => true ];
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
	 * Format an error message.
	 */
	private static function error( string $msgKey ): string {
		return '<strong class="error">'
			. wfMessage( $msgKey )->inContentLanguage()->escaped()
			. '</strong>';
	}
}
