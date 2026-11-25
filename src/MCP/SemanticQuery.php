<?php

namespace BlueSpice\SMWConnector\MCP;

use MediaWiki\Extension\WikiMCPTools\ExecutionHandler\DirectExecution;
use MediaWiki\Extension\WikiMCPTools\FieldSchema;
use MediaWiki\Extension\WikiMCPTools\IMcpTool;
use MediaWiki\Extension\WikiMCPTools\IMcpToolExecutionHandler;
use MediaWiki\Extension\WikiMCPTools\ToolAnnotations;
use MediaWiki\Extension\WikiMCPTools\ToolDefinition;

class SemanticQuery implements IMcpTool {

	/**
	 * @return string
	 */
	public function getKey(): string {
		return 'semanticQuery';
	}

	/**
	 * @return ToolDefinition
	 */
	public function getDefinition(): ToolDefinition {
		$strings = [ 'type' => 'array', 'items' => [ 'type' => 'string' ] ];
		$inputSchema = ( new FieldSchema() )
			->add( 'method', '"ask" to query pages by their properties, "properties" to list the properties', [
				'type' => 'string', 'enum' => [ 'ask', 'properties' ],
			] )
			->addString( 'conditions', 'For "ask": the query conditions, e.g. "[[Category:Asset]][[Owner::Alice]]"' )
			->add( 'printouts', 'For "ask": properties to return for each page, e.g. ["Owner", "Location"]', $strings )
			->addString( 'sort', 'For "ask": property to sort by' )
			->add( 'order', 'For "ask": sort order', [ 'type' => 'string', 'enum' => [ 'asc', 'desc' ] ] )
			->addString( 'filter', 'For "properties": only properties whose name starts with this' )
			->addInteger( 'limit', 'Maximum number of results (default 20, max 100)' )
			->addString( 'continue', 'Value of "continue" from the previous call, to get the next results' )
			->setRequired( [ 'method' ] );

		$valueSchema = ( new FieldSchema() )
			->addString( 'property', 'Property name' )
			->add( 'values', 'Values', $strings )
			->setRequired( [ 'property', 'values' ] );
		$resultSchema = ( new FieldSchema() )
			->addString( 'title', 'Page title' )
			->addString( 'url', 'Link to the page' )
			->addArray( 'values', 'Values of the requested printouts', $valueSchema )
			->setRequired( [ 'title', 'url', 'values' ] );
		$propertySchema = ( new FieldSchema() )
			->addString( 'name', 'Property name, for conditions and printouts' )
			->addString( 'type', 'Data type, e.g. "Page", "Text", "Date"' )
			->addInteger( 'usageCount', 'How often the property is used' )
			->setRequired( [ 'name', 'type', 'usageCount' ] );

		$outputSchema = ( new FieldSchema() )
			->addArray( 'results', 'Pages found by "ask"', $resultSchema )
			->addArray( 'properties', 'Properties listed by "properties"', $propertySchema )
			->addInteger( 'count', 'Number of results in this response' )
			->addString( 'continue', 'Pass this as "continue" to get more results; null if there are no more' )
			->setNullable( 'continue' )
			->setRequired( [ 'results', 'properties', 'count' ] );

		return new ToolDefinition(
			'Query structured data',
			'Query pages by their Semantic MediaWiki properties ("ask"), or list the properties you can query'
				. ' ("properties"). Use "properties" first if you do not know the property names. For text search'
				. ' use findPages. Example: {"method": "ask", "conditions": "[[Category:Asset]][[Owner::Alice]]",'
				. ' "printouts": ["Type", "Location"]}',
			$inputSchema,
			$outputSchema,
			new ToolAnnotations( readOnly: true )
		);
	}

	/**
	 * @return IMcpToolExecutionHandler
	 */
	public function getExecutionMethod(): IMcpToolExecutionHandler {
		return new DirectExecution( [
			'class' => SemanticQueryExecution::class,
			'services' => [ 'MCP.PageResolver' ]
		] );
	}
}
