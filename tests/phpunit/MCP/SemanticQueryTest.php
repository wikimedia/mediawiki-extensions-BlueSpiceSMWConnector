<?php

namespace BlueSpice\SMWConnector\Tests\MCP;

use BlueSpice\SMWConnector\Hook\RegisterMCPTools;
use BlueSpice\SMWConnector\MCP\SemanticQuery;
use BlueSpice\SMWConnector\MCP\SemanticQueryExecution;
use InvalidArgumentException;
use MediaWiki\Extension\WikiMCPTools\ExecutionHandler\DirectExecution;
use MediaWiki\Extension\WikiMCPTools\PageResolver;
use MediaWiki\MediaWikiServices;
use PHPUnit\Framework\TestCase;

/**
 * @covers \BlueSpice\SMWConnector\MCP\SemanticQuery
 * @covers \BlueSpice\SMWConnector\MCP\SemanticQueryExecution
 * @covers \BlueSpice\SMWConnector\Hook\RegisterMCPTools
 */
class SemanticQueryTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		if ( !class_exists( PageResolver::class ) ) {
			$this->markTestSkipped( 'WikiMCPTools is not installed' );
		}
	}

	private function newExecution(): SemanticQueryExecution {
		return new SemanticQueryExecution( $this->createMock( PageResolver::class ) );
	}

	public function testDefinition() {
		$tool = new SemanticQuery();
		$definition = $tool->getDefinition()->jsonSerialize();
		$input = $definition['inputSchema']->jsonSerialize();
		$this->assertSame( 'semanticQuery', $tool->getKey() );
		$this->assertSame( [ 'method' ], $input['required'] );
		$this->assertSame( [ 'ask', 'properties' ], $input['properties']['method']['enum'] );
		$this->assertTrue( $definition['annotations']['readOnlyHint'] );
		$this->assertInstanceOf( DirectExecution::class, $tool->getExecutionMethod() );
		$output = $definition['outputSchema']->jsonSerialize()['properties'];
		$this->assertSame( [ 'results', 'properties', 'count', 'continue' ], array_keys( $output ) );
		$this->assertSame(
			[ 'title', 'url', 'values' ],
			array_keys( $output['results']['items']['properties'] )
		);
		$this->assertSame(
			[ 'name', 'type', 'usageCount' ],
			array_keys( $output['properties']['items']['properties'] )
		);
	}

	public function testBuildRawParams() {
		$this->assertSame(
			[ '[[Category:Asset]][[Owner::Alice]]', '?Type', '?Location', 'limit=20', 'offset=0' ],
			$this->newExecution()->buildRawParams(
				'[[Category:Asset]][[Owner::Alice]]', [ 'Type', '?Location' ], null, null
			)
		);
	}

	public function testSortAndOrder() {
		$params = $this->newExecution()->buildRawParams( '[[Category:Asset]]', [], 5, 10, 'Owner', 'desc' );
		$this->assertSame( [ '[[Category:Asset]]', 'limit=5', 'offset=10', 'sort=Owner', 'order=desc' ], $params );
	}

	public function testLimitIsCapped() {
		$params = $this->newExecution()->buildRawParams( '[[Category:Asset]]', [], 5000, -3 );
		$this->assertContains( 'limit=100', $params );
		$this->assertContains( 'offset=0', $params );
	}

	public static function provideInvalid() {
		return [
			'pipe in conditions' => [ '[[Category:Asset]]|limit=5000', [] ],
			'pipe in printout' => [ '[[Category:Asset]]', [ 'Type|format=csv' ] ],
			'no condition' => [ 'Category:Asset', [] ],
			'empty printout' => [ '[[Category:Asset]]', [ ' ' ] ],
			'inverse printout' => [ '[[Category:Asset]]', [ '-Owner' ] ],
			'chained printout' => [ '[[Category:Asset]]', [ 'Owner.Location' ] ],
		];
	}

	/**
	 * @dataProvider provideInvalid
	 */
	public function testInvalidInputIsRejected( string $conditions, array $printouts ) {
		$this->expectException( InvalidArgumentException::class );
		$this->newExecution()->buildRawParams( $conditions, $printouts, null, null );
	}

	public function testNotRegisteredWithoutWikiMCPToolsServices() {
		$services = $this->createMock( MediaWikiServices::class );
		$services->method( 'hasService' )->willReturn( false );
		$services->expects( $this->never() )->method( 'getService' );
		( new RegisterMCPTools() )->onMediaWikiServices( $services );
	}

	public function testZeroLimitMeansDefault() {
		$params = $this->newExecution()->buildRawParams( '[[Category:Asset]]', [], 0, null );
		$this->assertContains( 'limit=20', $params );
	}
}
