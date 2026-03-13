<?php

namespace MediaWiki\Extension\Variables\Tests\Unit;

use MediaWiki\Extension\Variables\ParserFunctions;
use MediaWiki\Extension\Variables\VariableStore;
use ParserOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ParserFunctionsTest extends TestCase {

	// --- normalizeOptional ---

	#[DataProvider( 'normalizeOptionalProvider' )]
	public function testNormalizeOptional( ?string $input, ?string $expected ): void {
		$this->assertSame( $expected, ParserFunctions::normalizeOptional( $input ) );
	}

	public static function normalizeOptionalProvider(): array {
		return [
			'null stays null' => [ null, null ],
			'empty string becomes null' => [ '', null ],
			'whitespace-only becomes null' => [ '   ', null ],
			'tabs become null' => [ "\t", null ],
			'value is preserved' => [ 'Custom', 'Custom' ],
			'value is trimmed' => [ '  Custom  ', 'Custom' ],
			'zero is preserved' => [ '0', '0' ],
			'html content preserved' => [ 'Y<sub>1</sub>', 'Y<sub>1</sub>' ],
		];
	}

	// --- isDisplayOff ---

	#[DataProvider( 'isDisplayOffProvider' )]
	public function testIsDisplayOff( ?string $input, bool $expected ): void {
		$this->assertSame( $expected, ParserFunctions::isDisplayOff( $input ) );
	}

	public static function isDisplayOffProvider(): array {
		return [
			'null means show' => [ null, false ],
			'off hides' => [ 'off', true ],
			'OFF hides (case-insensitive)' => [ 'OFF', true ],
			'Off hides (case-insensitive)' => [ 'Off', true ],
			'no hides' => [ 'no', true ],
			'false hides' => [ 'false', true ],
			'0 hides' => [ '0', true ],
			'on means show' => [ 'on', false ],
			'yes means show' => [ 'yes', false ],
			'random string means show' => [ 'whatever', false ],
			'empty string means show' => [ '', false ],
		];
	}

	// --- inlineRef ---

	public function testInlineRefBuildsCorrectHtml(): void {
		$html = ParserFunctions::inlineRef( 'X', 'X' );
		$this->assertSame(
			'<span class="mw-variables-ref"><a href="#mw-variables-def-X">X</a></span>',
			$html
		);
	}

	public function testInlineRefEscapesKey(): void {
		$html = ParserFunctions::inlineRef( 'a"b', 'label' );
		$this->assertStringContainsString( '#mw-variables-def-a&quot;b', $html );
	}

	// --- processVar ---

	public function testProcessVarDefinesAndDisplaysInline(): void {
		$output = new ParserOutput();
		$result = ParserFunctions::processVar( $output, 'X', '<math>1</math>', null, null );

		$this->assertSame( 'ok', $result['status'] );
		$this->assertSame(
			ParserFunctions::inlineRef( 'X', 'X' ),
			$result['inline']
		);
		$this->assertSame( '<math>1</math>', VariableStore::get( $output, 'X' )['definition'] );
	}

	public function testProcessVarWithBlankLabelUsesDefault(): void {
		$output = new ParserOutput();
		// Blank label (already normalized to null by caller).
		$result = ParserFunctions::processVar( $output, 'X', '<math>1</math>', null, null );

		$this->assertSame( 'X', VariableStore::get( $output, 'X' )['label'] );
		$this->assertStringContainsString( '>X</a>', $result['inline'] );
	}

	public function testProcessVarWithExplicitLabel(): void {
		$output = new ParserOutput();
		$result = ParserFunctions::processVar( $output, 'X', '<math>1</math>', 'Custom', null );

		$this->assertSame( 'Custom', VariableStore::get( $output, 'X' )['label'] );
		$this->assertStringContainsString( '>Custom</a>', $result['inline'] );
	}

	public function testProcessVarDisplayOffHidesInline(): void {
		$output = new ParserOutput();
		$result = ParserFunctions::processVar( $output, 'X', '<math>1</math>', null, 'off' );

		$this->assertSame( 'ok', $result['status'] );
		$this->assertSame( '', $result['inline'] );
		// Variable is still stored.
		$this->assertNotNull( VariableStore::get( $output, 'X' ) );
	}

	public function testProcessVarReferenceOnlyWithExistingVar(): void {
		$output = new ParserOutput();
		VariableStore::define( $output, 'X', '<math>1</math>', 'X' );

		$result = ParserFunctions::processVar( $output, 'X', null, null, null );

		$this->assertSame( 'ok', $result['status'] );
		$this->assertStringContainsString( '>X</a>', $result['inline'] );
	}

	public function testProcessVarReferenceOnlyUndefined(): void {
		$output = new ParserOutput();
		$result = ParserFunctions::processVar( $output, 'Z', null, null, null );

		$this->assertSame( 'undefined', $result['status'] );
		$this->assertStringContainsString( '>Z</a>', $result['inline'] );
	}

	public function testProcessVarRedefinitionConflict(): void {
		$output = new ParserOutput();
		ParserFunctions::processVar( $output, 'X', 'first', null, null );
		$result = ParserFunctions::processVar( $output, 'X', 'second', null, null );

		$this->assertSame( 'redefined', $result['status'] );
		// First definition wins.
		$this->assertSame( 'first', VariableStore::get( $output, 'X' )['definition'] );
	}

	public function testProcessVarRedefinitionSameValueIsOk(): void {
		$output = new ParserOutput();
		ParserFunctions::processVar( $output, 'X', 'same', null, null );
		$result = ParserFunctions::processVar( $output, 'X', 'same', null, null );

		$this->assertSame( 'ok', $result['status'] );
	}

	public function testProcessVarAdoptsLabelOnReference(): void {
		$output = new ParserOutput();
		// First definition with default label.
		ParserFunctions::processVar( $output, 'Y1', '<math>y</math>', null, null );
		// Later reference provides an explicit label.
		$result = ParserFunctions::processVar( $output, 'Y1', null, 'Y<sub>1</sub>', null );

		$this->assertSame( 'Y<sub>1</sub>', VariableStore::get( $output, 'Y1' )['label'] );
		$this->assertStringContainsString( '>Y<sub>1</sub></a>', $result['inline'] );
	}

	public function testProcessVarBlankParamsMatchOmitted(): void {
		// Simulates a wrapper template that always passes |label=|display=
		// (already normalized to null by the caller).
		$output1 = new ParserOutput();
		$result1 = ParserFunctions::processVar( $output1, 'X', '<math>1</math>', null, null );

		$output2 = new ParserOutput();
		$result2 = ParserFunctions::processVar( $output2, 'X', '<math>1</math>', null, null );

		$this->assertSame( $result1, $result2 );
		$this->assertSame(
			VariableStore::get( $output1, 'X' ),
			VariableStore::get( $output2, 'X' )
		);
	}

	// --- renderShowVars ---

	public function testRenderShowVarsEmpty(): void {
		$this->assertSame(
			'<ul class="mw-variables-list">' . "\n\n" . '</ul>',
			ParserFunctions::renderShowVars( [] )
		);
	}

	public function testRenderShowVarsSingleVar(): void {
		$vars = [ 'X' => [ 'label' => 'X', 'definition' => '<math>1</math>' ] ];
		$html = ParserFunctions::renderShowVars( $vars );

		$this->assertStringContainsString( 'id="mw-variables-def-X"', $html );
		$this->assertStringContainsString( '<b>X</b> = <math>1</math>', $html );
		$this->assertStringStartsWith( '<ul class="mw-variables-list">', $html );
	}

	public function testRenderShowVarsPreservesOrder(): void {
		$vars = [
			'A' => [ 'label' => 'A', 'definition' => 'def-a' ],
			'B' => [ 'label' => 'B<sub>1</sub>', 'definition' => 'def-b' ],
		];
		$html = ParserFunctions::renderShowVars( $vars );

		$posA = strpos( $html, 'mw-variables-def-A' );
		$posB = strpos( $html, 'mw-variables-def-B' );
		$this->assertLessThan( $posB, $posA );
		$this->assertStringContainsString( '<b>B<sub>1</sub></b>', $html );
	}

	public function testRenderShowVarsEscapesId(): void {
		$vars = [ 'a"b' => [ 'label' => 'ab', 'definition' => 'def' ] ];
		$html = ParserFunctions::renderShowVars( $vars );

		$this->assertStringContainsString( 'id="mw-variables-def-a&quot;b"', $html );
	}
}
