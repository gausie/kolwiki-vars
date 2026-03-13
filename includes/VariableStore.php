<?php

namespace MediaWiki\Extension\Variables;

use ParserOutput;

/**
 * Manages variable storage on ParserOutput.
 *
 * Variables are stored via ParserOutput::setExtensionData(), which is the
 * standard MediaWiki mechanism for carrying page-scoped state across parser
 * function invocations during a single parse. This is the same approach
 * used by the Cite extension for reference collection.
 *
 * The data structure stored is an ordered associative array:
 *   key => [ 'definition' => string, 'label' => string ]
 *
 * Ordering is by first definition (array insertion order).
 */
class VariableStore {

	private const DATA_KEY = 'Variables:definitions';

	/**
	 * Get all defined variables from the current parse.
	 *
	 * @return array<string, array{definition: string, label: string}>
	 */
	public static function getAll( ParserOutput $output ): array {
		return $output->getExtensionData( self::DATA_KEY ) ?? [];
	}

	/**
	 * Get a single variable definition, or null if not defined.
	 *
	 * @return array{definition: string, label: string}|null
	 */
	public static function get( ParserOutput $output, string $key ): ?array {
		$vars = self::getAll( $output );
		return $vars[$key] ?? null;
	}

	/**
	 * Define a variable. First definition wins — returns false if the key
	 * already exists with a different definition (redefinition conflict).
	 *
	 * @return bool True if stored (new definition), false if conflict.
	 */
	public static function define(
		ParserOutput $output,
		string $key,
		string $definition,
		string $label
	): bool {
		$vars = self::getAll( $output );

		if ( isset( $vars[$key] ) ) {
			// First definition wins. Report conflict if definition differs.
			return $vars[$key]['definition'] === $definition;
		}

		$vars[$key] = [
			'definition' => $definition,
			'label' => $label,
		];

		$output->setExtensionData( self::DATA_KEY, $vars );
		return true;
	}

	/**
	 * Adopt an explicit label for an existing variable, but only if the
	 * stored label is still the auto-generated default (escaped key).
	 * This allows a later call with an explicit label to upgrade a
	 * variable that was first defined with a blank/absent label.
	 */
	public static function adoptLabel(
		ParserOutput $output,
		string $key,
		string $label
	): void {
		$vars = self::getAll( $output );
		if ( !isset( $vars[$key] ) ) {
			return;
		}

		$defaultLabel = htmlspecialchars( $key, ENT_NOQUOTES );
		if ( $vars[$key]['label'] === $defaultLabel ) {
			$vars[$key]['label'] = $label;
			$output->setExtensionData( self::DATA_KEY, $vars );
		}
	}
}
