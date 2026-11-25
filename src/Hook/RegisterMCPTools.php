<?php

namespace BlueSpice\SMWConnector\Hook;

use BlueSpice\SMWConnector\MCP\SemanticQuery;
use MediaWiki\Hook\MediaWikiServicesHook;
use MediaWiki\MediaWikiServices;

/**
 * Registers the semanticQuery tool in WikiMCPTools when that extension is loaded
 */
class RegisterMCPTools implements MediaWikiServicesHook {

	/**
	 * @param MediaWikiServices $services
	 * @return void
	 */
	public function onMediaWikiServices( $services ): void {
		// MCP.PageResolver came with the WikiMCPTools version the tool is written for
		if ( !$services->hasService( 'MCP.ToolRegistry' ) || !$services->hasService( 'MCP.PageResolver' ) ) {
			return;
		}
		$services->getService( 'MCP.ToolRegistry' )->registerTool( new SemanticQuery() );
	}
}
