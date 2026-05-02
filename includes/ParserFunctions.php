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

		$result = self::processVar( $output, $key, $definition, $label, $display );

		// Handle tracking categories and warning messages
		if ( $result['status'] === 'redefined' ) {
			$parser->addTrackingCategory( 'variables-redefined-category' );
			$result['warning'] = '<span class="mw-variables-warning">'
				. wfMessage( 'variables-warning-redefined', $key )
					->inContentLanguage()->parse()
				. '</span>';
		} elseif ( $result['status'] === 'undefined' ) {
			if ( $parser->getTitle()->getNamespace() === NS_MAIN ) {
				$parser->addTrackingCategory( 'variables-undefined-category' );
			}
		}

		$html = ( $result['inline'] ?? '' ) . ( $result['warning'] ?? '' );
		return [ $html, 'noparse' => true, 'isHTML' => true ];
	}

	/**
	 * Core logic for processing a #mathvar call.
	 *
	 * Pure function of the store state — no Parser/PPFrame dependencies.
	 * Returns an array with:
	 *   'status'  => 'ok' | 'redefined' | 'undefined'
	 *   'inline'  => HTML string for inline display (empty if hidden)
	 *   'warning' => '' (placeholder for caller to fill with MW message)
	 *
	 * @param \ParserOutput $output
	 * @param string $key
	 * @param ?string $definition
	 * @param ?string $label Explicit label (null = use default)
	 * @param ?string $display Display param (null = normal display)
	 * @return array{status: string, inline: string, warning: string}
	 */
	public static function processVar(
		\ParserOutput $output,
		string $key,
		?string $definition,
		?string $label,
		?string $display
	): array {
		$defaultLabel = htmlspecialchars( $key, ENT_NOQUOTES );
		$hideInline = self::isDisplayOff( $display );
		$status = 'ok';

		if ( $definition !== null && $definition !== '' ) {
			$ok = VariableStore::define( $output, $key, $definition, $label ?? $defaultLabel );
			if ( !$ok ) {
				$status = 'redefined';
			}
		} else {
			if ( VariableStore::get( $output, $key ) === null ) {
				$status = 'undefined';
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

		$inline = $hideInline ? '' : self::inlineRef( $key, $displayLabel );

		return [ 'status' => $status, 'inline' => $inline, 'warning' => '' ];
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
		$vars = VariableStore::getAll( $parser->getOutput() );

		if ( count( $vars ) === 0 ) {
			return [ '', 'noparse' => true, 'isHTML' => true ];
		}

		// noparse=false: the definition wikitext (including <math>) gets parsed.
		return [ self::renderShowVars( $vars ), 'noparse' => false ];
	}

	/**
	 * Render the variable list HTML from an array of variable entries.
	 *
	 * @param array<string, array{definition: string, label: string}> $vars
	 * @return string HTML/wikitext hybrid (labels are HTML, definitions are wikitext)
	 */
	public static function renderShowVars( array $vars ): string {
		$items = [];
		foreach ( $vars as $key => $entry ) {
			$id = 'mw-variables-def-' . htmlspecialchars( $key, ENT_QUOTES );
			$items[] = '<li id="' . $id . '"><b>' . $entry['label']
				. '</b> = ' . $entry['definition'] . '</li>';
		}

		return '<ul class="mw-variables-list">' . "\n"
			. implode( "\n", $items ) . "\n"
			. '</ul>';
	}

	/**
	 * Build the inline HTML for a variable reference link.
	 */
	public static function inlineRef( string $key, string $label ): string {
		$anchor = '#mw-variables-def-' . htmlspecialchars( $key, ENT_QUOTES );
		return '<span class="mw-variables-ref"><a href="' . $anchor . '">' . $label . '</a></span>';
	}

	/**
	 * Normalize an optional string parameter.
	 * Blank or whitespace-only values are treated as absent (null).
	 */
	public static function normalizeOptional( ?string $value ): ?string {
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
	public static function isDisplayOff( ?string $display ): bool {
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
