<?php

namespace BlueSpice\SMWConnector\Hook;

use MediaWiki\Hook\PageMoveCompleteHook;
use MediaWiki\Logging\ManualLogEntry;
use MediaWiki\Page\Hook\PageDeleteCompleteHook;
use MediaWiki\Page\Hook\PageUndeleteCompleteHook;
use MediaWiki\Page\ProperPageIdentity;
use MediaWiki\Permissions\Authority;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Storage\Hook\PageSaveCompleteHook;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use SMW\Services\ServicesFactory;

class UpdateRootPageOnSubpageCreation implements
	PageSaveCompleteHook,
	PageDeleteCompleteHook,
	PageMoveCompleteHook,
	PageUndeleteCompleteHook
{

	/**
	 * @param TitleFactory $titleFactory
	 */
	public function __construct(
		private readonly TitleFactory $titleFactory
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function onPageDeleteComplete(
		ProperPageIdentity $page, Authority $deleter, string $reason, int $pageID, RevisionRecord $deletedRev,
		ManualLogEntry $logEntry, int $archivedRevisionCount
	) {
		$title = $this->titleFactory->castFromPageIdentity( $page );
		$this->updateAncestors( [ $title ] );
	}

	/**
	 * @inheritDoc
	 */
	public function onPageUndeleteComplete(
		ProperPageIdentity $page, Authority $restorer, string $reason, RevisionRecord $restoredRev,
		ManualLogEntry $logEntry, int $restoredRevisionCount, bool $created, array $restoredPageIds
	): void {
		if ( $created ) {
			$title = $this->titleFactory->castFromPageIdentity( $page );
			$this->updateAncestors( [ $title ] );
		}
	}

	/**
	 * @inheritDoc
	 */
	public function onPageMoveComplete( $old, $new, $user, $pageid, $redirid, $reason, $revision ) {
		$this->updateAncestors( [
			$this->titleFactory->newFromLinkTarget( $old ),
			$this->titleFactory->newFromLinkTarget( $new )
		] );
	}

	/**
	 * @inheritDoc
	 */
	public function onPageSaveComplete( $wikiPage, $user, $summary, $flags, $revisionRecord, $editResult ) {
		if ( $flags & EDIT_NEW ) {
			$this->updateAncestors( [ $wikiPage->getTitle() ] );
		}
	}

	/**
	 * @param Title[] $titles
	 * @return void
	 */
	private function updateAncestors( array $titles ): void {
		if ( !class_exists( ServicesFactory::class ) ) {
			return;
		}
		$smw = ServicesFactory::getInstance();

		$ancestors = [];
		foreach ( $titles as $title ) {
			if ( !$title->isSubpage() ||
				!$smw->getNamespaceExaminer()->isSemanticEnabled( $title->getNamespace() )
			) {
				continue;
			}

			while ( $title->isSubpage() ) {
				$parent = $title->getBaseTitle();
				if ( $parent->equals( $title ) ) {
					break;
				}
				$ancestors[$parent->getPrefixedDBkey()] = $parent;
				$title = $parent;
			}
		}

		if ( $ancestors === [] ) {
			return;
		}

		$jobFactory = $smw->newJobFactory();
		foreach ( $ancestors as $ancestor ) {
			$jobFactory->newUpdateJob(
				$ancestor,
				[ 'origin' => 'smw-connector-subpage-modified' ]
			)->lazyPush();
		}
	}
}
