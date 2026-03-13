<?php

namespace MediaWiki\Extension\Variables\Tests\Unit;

use MediaWiki\Extension\Variables\VariableStore;
use ParserOutput;
use PHPUnit\Framework\TestCase;

class VariableStoreTest extends TestCase {

	public function testGetAllReturnsEmptyArrayInitially(): void {
		$output = new ParserOutput();
		$this->assertSame( [], VariableStore::getAll( $output ) );
	}

	public function testGetReturnsNullForUndefinedKey(): void {
		$output = new ParserOutput();
		$this->assertNull( VariableStore::get( $output, 'X' ) );
	}

	public function testDefineStoresVariable(): void {
		$output = new ParserOutput();
		$ok = VariableStore::define( $output, 'X', '<math>x</math>', 'X' );

		$this->assertTrue( $ok );
		$this->assertSame(
			[ 'definition' => '<math>x</math>', 'label' => 'X' ],
			VariableStore::get( $output, 'X' )
		);
	}

	public function testDefinePreservesInsertionOrder(): void {
		$output = new ParserOutput();
		VariableStore::define( $output, 'A', 'def-a', 'A' );
		VariableStore::define( $output, 'B', 'def-b', 'B' );
		VariableStore::define( $output, 'C', 'def-c', 'C' );

		$this->assertSame( [ 'A', 'B', 'C' ], array_keys( VariableStore::getAll( $output ) ) );
	}

	public function testFirstDefinitionWins(): void {
		$output = new ParserOutput();
		VariableStore::define( $output, 'X', 'first', 'X' );
		$ok = VariableStore::define( $output, 'X', 'second', 'X' );

		$this->assertFalse( $ok );
		$this->assertSame( 'first', VariableStore::get( $output, 'X' )['definition'] );
	}

	public function testRedefinitionWithSameValueSucceeds(): void {
		$output = new ParserOutput();
		VariableStore::define( $output, 'X', 'same', 'X' );
		$ok = VariableStore::define( $output, 'X', 'same', 'X' );

		$this->assertTrue( $ok );
	}

	public function testAdoptLabelUpgradesDefaultLabel(): void {
		$output = new ParserOutput();
		// Define with the default label (escaped key).
		VariableStore::define( $output, 'Y1', '<math>y</math>', 'Y1' );

		// Adopt an explicit label — should replace the default.
		VariableStore::adoptLabel( $output, 'Y1', 'Y<sub>1</sub>' );

		$this->assertSame( 'Y<sub>1</sub>', VariableStore::get( $output, 'Y1' )['label'] );
	}

	public function testAdoptLabelDoesNotOverrideExplicitLabel(): void {
		$output = new ParserOutput();
		VariableStore::define( $output, 'X', '<math>x</math>', 'Custom' );

		// Trying to adopt — should not overwrite 'Custom' since it's not the default.
		VariableStore::adoptLabel( $output, 'X', 'Other' );

		$this->assertSame( 'Custom', VariableStore::get( $output, 'X' )['label'] );
	}

	public function testAdoptLabelIgnoresUndefinedKey(): void {
		$output = new ParserOutput();
		// Should not throw or create an entry.
		VariableStore::adoptLabel( $output, 'nope', 'label' );

		$this->assertNull( VariableStore::get( $output, 'nope' ) );
	}
}
