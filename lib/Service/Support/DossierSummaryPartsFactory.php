<?php

/**
 * Wires the default collaborators of a dossier summary.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use OCA\Filinq\Service\BaseLabelResolver;
use OCA\Filinq\Service\DossierEntityCollector;
use OCA\Filinq\Service\DossierFolderResolver;
use OCA\Filinq\Service\DossierObjectRepository;
use OCA\Filinq\Service\DossierPlaceholderRanker;
use OCA\Filinq\Service\Grounds\RefusalGroundsLegacyMap;
use OCA\Filinq\Service\Grounds\RefusalGroundsResolver;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds the repository, label resolver, ranker and collector a summary reads through.
 *
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md
 */
final class DossierSummaryPartsFactory {
	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager Knows whether OpenRegister is installed
	 * @param ContainerInterface $container  Resolves OpenRegister services
	 * @param LoggerInterface    $logger     Structured logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The default collaborators, wired on the folder resolver and the OpenRegister container.
	 *
	 * @param DossierFolderResolver $folders Resolves the dossier folder reference
	 *
	 * @return DossierSummaryParts The assembled collaborators.
	 *
	 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md
	 */
	public function assemble(DossierFolderResolver $folders): DossierSummaryParts {
		$appManager = $this->appManager;
		$container  = $this->container;
		$logger     = $this->logger;
		$repository = new DossierObjectRepository(appManager: $appManager, container: $container, folders: $folders, logger: $logger);
		$labels     = new BaseLabelResolver(
			repository: $repository,
			logger: $logger,
			grounds: new RefusalGroundsResolver(appManager: $appManager, container: $container, logger: $logger),
			legacy: new RefusalGroundsLegacyMap()
		);
		$ranker     = new DossierPlaceholderRanker(repository: $repository, logger: $logger);

		return new DossierSummaryParts(
			repository: $repository,
			labelResolver: $labels,
			ranker: $ranker,
			collector: new DossierEntityCollector(repository: $repository, labelResolver: $labels, ranker: $ranker, logger: $logger)
		);

	}//end assemble()

}//end class
