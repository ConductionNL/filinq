<?php

/**
 * Filinq integrity scan command
 *
 * `occ filinq:integrity:scan` runs the whole-collection integrity scan now,
 * stores the run, prints the counts and each finding, and exits 1 when it
 * found anything (whole-collection-integrity-scan REQ-DIS-02).
 *
 * @category Command
 * @package  OCA\Filinq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://filinq.app
 *
 * @spec openspec/changes/archive/2026-11-20-whole-collection-integrity-scan/tasks.md#task-2-nightly-job-occ-command-and-notification
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Command;

use OCA\Filinq\Kernel\Contracts\IntegrityScanServiceInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ filinq:integrity:scan`.
 *
 * @spec openspec/changes/archive/2026-11-20-whole-collection-integrity-scan/tasks.md#task-2-nightly-job-occ-command-and-notification
 */
class IntegrityScanCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param IntegrityScanServiceInterface $scan The scan.
	 */
	public function __construct(
		private readonly IntegrityScanServiceInterface $scan,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name and describe the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-whole-collection-integrity-scan/tasks.md#task-2-nightly-job-occ-command-and-notification
	 */
	protected function configure(): void {
		$this->setName(name: 'filinq:integrity:scan')
			->setDescription(description: 'Check every dossier, final document and anonymisation link for missing, changed and orphaned files');
	}//end configure()

	/**
	 * Run the scan and print what it found.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0 for a clean collection, 1 when the scan found anything.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) `$input` is Symfony's Command::execute()
	 *                                               signature; the scan takes no options.
	 *
	 * @spec openspec/changes/archive/2026-11-20-whole-collection-integrity-scan/tasks.md#task-2-nightly-job-occ-command-and-notification
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$run = $this->scan->run(trigger: 'command');

		$this->report(output: $output, run: $run);

		if ($run['findings'] === []) {
			return Command::SUCCESS;
		}

		return Command::FAILURE;
	}//end execute()

	/**
	 * Print the totals and one line per finding.
	 *
	 * @param OutputInterface $output Where to print.
	 * @param array           $run    The scan run.
	 *
	 * @return void
	 *
	 * @spec exclude Helper of execute(); the behaviour is specified there.
	 */
	private function report(OutputInterface $output, array $run): void {
		$totals = [$run['checked'], $run['missing'], $run['changed'], $run['orphaned']];
		$output->writeln(sprintf('Checked %d records: %d missing, %d changed, %d orphaned.', ...$totals));
		foreach ($run['findings'] as $finding) {
			$output->writeln(
				sprintf('  %s  %s %s  file %d  %s', $finding['kind'], $finding['schema'], $finding['record'], $finding['fileId'], $finding['name'])
			);
		}
	}//end report()
}//end class
