<?php

/**
 * Test bootstrap for standalone PHPUnit (outside MediaWiki).
 *
 * Provides a minimal ParserOutput stub so that VariableStore can be
 * tested without a full MediaWiki installation. The stub implements
 * only getExtensionData/setExtensionData backed by a simple array.
 */

require_once __DIR__ . '/../vendor/autoload.php';

if ( !class_exists( ParserOutput::class ) ) {
	// @phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
	class ParserOutput {
		private array $extensionData = [];

		public function getExtensionData( string $key ): mixed {
			return $this->extensionData[$key] ?? null;
		}

		public function setExtensionData( string $key, mixed $value ): void {
			$this->extensionData[$key] = $value;
		}
	}
}
