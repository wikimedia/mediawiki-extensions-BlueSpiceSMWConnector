<?php

namespace BlueSpice\SMWConnector\MCP;

use InvalidArgumentException;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiMCPTools\IMcpTool;
use MediaWiki\Extension\WikiMCPTools\IMcpToolExecutor;
use MediaWiki\Extension\WikiMCPTools\PageResolver;
use MediaWiki\Permissions\Authority;
use SMW\DataItems\Property;
use SMW\DataTypeRegistry;
use SMW\ProcessingErrorMsgHandler;
use SMW\Query\PrintRequest;
use SMW\Query\QueryProcessor;
use SMW\RequestOptions;
use SMW\Services\ServicesFactory;
use SMW\StringCondition;

class SemanticQueryExecution implements IMcpToolExecutor {

	private const DEFAULT_LIMIT = 20;
	private const MAX_LIMIT = 100;
	private const PROPERTY_ROUNDS = 5;

	/**
	 * @param PageResolver $pageResolver
	 */
	public function __construct(
		private readonly PageResolver $pageResolver
	) {
	}

	/**
	 * @param IMcpTool $tool
	 * @param array $input
	 * @return array
	 */
	public function execute( IMcpTool $tool, array $input ): array {
		$limit = min( max( 1, (int)( $input['limit'] ?? 0 ) ?: self::DEFAULT_LIMIT ), self::MAX_LIMIT );
		$continue = isset( $input['continue'] ) && $input['continue'] !== '' ? (int)$input['continue'] : null;

		$response = match ( $input['method'] ?? null ) {
			'ask' => $this->ask( $input, $limit, $continue ?? 0 ),
			'properties' => $this->properties( $input['filter'] ?? '', $limit, $continue ),
			default => throw new InvalidArgumentException( '"method" must be "ask" or "properties".' ),
		};
		return $response + [ 'results' => [], 'properties' => [] ];
	}

	/**
	 * Parameters for the #ask query processor
	 *
	 * @param string $conditions
	 * @param string[] $printouts
	 * @param int|null $limit
	 * @param int|null $offset
	 * @param string|null $sort
	 * @param string|null $order
	 * @return string[]
	 */
	public function buildRawParams(
		string $conditions, array $printouts, ?int $limit, ?int $offset, ?string $sort = null, ?string $order = null
	): array {
		$conditions = trim( $conditions );
		if ( !str_starts_with( $conditions, '[[' ) ) {
			throw new InvalidArgumentException(
				'"conditions" must start with a condition in double brackets, e.g. "[[Category:Asset]]".'
			);
		}
		$params = [ $conditions ];
		foreach ( $printouts as $printout ) {
			$printout = ltrim( trim( $printout ), '?' );
			if ( $printout === '' ) {
				throw new InvalidArgumentException( 'A printout is empty. Give property names, e.g. ["Owner"].' );
			}
			// Both read values of other pages, which the user may not be allowed to read
			if ( str_starts_with( $printout, '-' ) || str_contains( $printout, '.' ) ) {
				throw new InvalidArgumentException( "Printout \"$printout\": inverse (\"-\") and chained (\".\")"
					. ' printouts are not supported. Query the other pages directly.' );
			}
			$params[] = "?$printout";
		}
		$params[] = 'limit=' . min( max( 1, $limit ?: self::DEFAULT_LIMIT ), self::MAX_LIMIT );
		$params[] = 'offset=' . max( 0, $offset ?? 0 );
		if ( $sort !== null && $sort !== '' ) {
			$params[] = "sort=$sort";
			$params[] = 'order=' . ( $order === 'desc' ? 'desc' : 'asc' );
		}

		foreach ( $params as $param ) {
			if ( str_contains( $param, '|' ) ) {
				throw new InvalidArgumentException(
					'"|" is not allowed. Put each printout in "printouts" and use "limit" and "sort" for options.'
				);
			}
		}
		return $params;
	}

	/**
	 * @param array $input
	 * @param int $limit
	 * @param int $offset
	 * @return array
	 */
	private function ask( array $input, int $limit, int $offset ): array {
		$rawParams = $this->buildRawParams(
			$input['conditions'] ?? '', $input['printouts'] ?? [], $limit, $offset,
			$input['sort'] ?? null, $input['order'] ?? null
		);
		[ $query ] = QueryProcessor::getQueryAndParamsFromFunctionParams(
			$rawParams, SMW_OUTPUT_WIKI, QueryProcessor::SPECIAL_PAGE, false
		);
		$result = ServicesFactory::getInstance()->getStore()->getQueryResult( $query );
		$errors = array_merge( $query->getErrors(), $result->getErrors() );
		if ( $errors ) {
			throw new InvalidArgumentException( 'The query has errors: ' . implode( ' ', array_map(
				'strip_tags', ProcessingErrorMsgHandler::normalizeAndDecodeMessages( $errors )
			) ) );
		}

		$authority = $this->getPerformer();
		$results = [];
		for ( $row = $result->getNext(); $row !== false; $row = $result->getNext() ) {
			$title = $row[0]->getResultSubject()->getTitle();
			if ( !$title || !$authority->definitelyCan( 'read', $title ) ) {
				continue;
			}
			$values = [];
			foreach ( $row as $field ) {
				if ( $field->getPrintRequest()->getMode() === PrintRequest::PRINT_THIS ) {
					continue;
				}
				$fieldValues = [];
				for ( $value = $field->getNextDataValue(); $value !== false; $value = $field->getNextDataValue() ) {
					$fieldValues[] = $value->getWikiValue();
				}
				$values[] = [ 'property' => $field->getPrintRequest()->getLabel(), 'values' => $fieldValues ];
			}
			$results[] = $this->pageResolver->describe( $title ) + [ 'values' => $values ];
		}

		return [
			'results' => $results,
			'count' => count( $results ),
			'continue' => $result->hasFurtherResults() ? (string)( $offset + $limit ) : null,
		];
	}

	/**
	 * @param string $filter Name prefix
	 * @param int $limit
	 * @param int|null $after Cursor from the previous call
	 * @return array
	 */
	private function properties( string $filter, int $limit, ?int $after ): array {
		$store = ServicesFactory::getInstance()->getStore();
		$types = DataTypeRegistry::getInstance();
		$properties = [];
		$more = false;
		// The list also has SMW's own properties; read on until there are enough user-defined ones
		for ( $round = 0; $round < self::PROPERTY_ROUNDS && count( $properties ) < $limit; $round++ ) {
			$options = new RequestOptions();
			$options->setLimit( self::MAX_LIMIT );
			if ( $after !== null ) {
				$options->setCursorAfter( $after );
			}
			if ( trim( $filter ) !== '' ) {
				$options->addStringCondition( trim( $filter ), StringCondition::STRCOND_PRE );
			}
			$list = $store->getPropertiesSpecial( $options )->fetchList();
			$more = count( $list ) === self::MAX_LIMIT;
			foreach ( $list as [ $property, $usageCount ] ) {
				if ( count( $properties ) === $limit ) {
					$more = true;
					break;
				}
				$after = $property->id;
				if ( $property instanceof Property && $property->isUserDefined() ) {
					$properties[] = [
						'name' => $property->getLabel(),
						'type' => $types->findTypeLabel( $property->findPropertyValueType() ),
						'usageCount' => $usageCount,
					];
				}
			}
			if ( !$more ) {
				break;
			}
		}

		return [
			'properties' => $properties,
			'count' => count( $properties ),
			'continue' => $more ? (string)$after : null,
		];
	}

	/**
	 * @return Authority
	 */
	protected function getPerformer(): Authority {
		return RequestContext::getMain()->getAuthority();
	}
}
