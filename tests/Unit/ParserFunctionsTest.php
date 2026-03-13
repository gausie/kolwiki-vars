<?php

namespace MediaWiki\Extension\Variables\Tests\Unit;

use MediaWiki\Extension\Variables\ParserFunctions;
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
}
