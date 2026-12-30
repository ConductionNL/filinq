<?php
/**
 * What happens when a decision to skip anonymising an entity could not stand.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\PolicyRejectedException;
use OCA\Filinq\Kernel\AppIdentity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tells the operator when a skip decision is not in force, and reverses one a prohibition refuses.
 *
 * A prohibition is a policy decision, so the skip is reversed and the operator is told which rule
 * refused it. Any other failure is operational: the skip stands, and the operator is asked to retry
 * so the missing consent request gets created.
 *
 * @spec openspec/specs/consent-management/spec.md
 */
class SkipDecisionFailures {

	/**
	 * Subject of the notification that a prohibition reversed a skip.
	 *
	 * @var string
	 */
	public const SUBJECT_REVERSED = 'skip_decision_reversed';

	/**
	 * Subject of the notification that the consent request failed and the skip stands.
	 *
	 * @var string
	 */
	public const SUBJECT_RETRY = 'skip_decision_consent_failed';

	/**
	 * OpenRegister's relation mapper, looked up by name because OpenRegister is an optional peer.
	 *
	 * @var string
	 */
	private const RELATION_MAPPER = 'OCA\OpenRegister\Db\EntityRelationMapper';

	/**
	 * Constructor.
	 *
	 * @param IManager           $notifications The notification manager.
	 * @param ITimeFactory       $time          The clock.
	 * @param ContainerInterface $container     Resolves OpenRegister's relation mapper by name.
	 * @param LoggerInterface    $logger        Records every failure.
	 */
	public function __construct(
		private readonly IManager $notifications,
		private readonly ITimeFactory $time,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Reverse a skip a prohibition rule refused, and tell the acting user which rule and entity.
	 *
	 * The reversal is a true to false change, which the listener ignores, so it does not loop.
	 *
	 * @param SkipDecision            $decision  The refused decision.
	 * @param PolicyRejectedException $rejection The refusal, naming the rule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function rejected(SkipDecision $decision, PolicyRejectedException $rejection): void {
		$this->logger->warning(
			'Prohibition rule {rule} refused skipping anonymisation of relation {relation}; the skip is reversed.',
			['rule' => $rejection->getRuleName(), 'relation' => $decision->relationId()]
		);

		$this->reverse(decision: $decision);
		$this->notify(
			decision: $decision,
			subject: [self::SUBJECT_REVERSED, ['rule' => $rejection->getRuleName(), 'entity' => $decision->entityText]]
		);
	}//end rejected()

	/**
	 * Ask the acting user to retry a consent request that failed; the skip stands.
	 *
	 * The caller has logged the failure itself.
	 *
	 * @param SkipDecision $decision The decision whose consent request failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function failed(SkipDecision $decision): void {
		$this->notify(decision: $decision, subject: [self::SUBJECT_RETRY, []]);
	}//end failed()

	/**
	 * Set the relation's skip back to false for the acting user; a failure is logged, never thrown.
	 *
	 * @param SkipDecision $decision The refused decision.
	 *
	 * @return void
	 */
	private function reverse(SkipDecision $decision): void {
		try {
			$this->container->get(self::RELATION_MAPPER)
				->updateDecisionMetadata($decision->relation, ['skipAnonymization' => false], $decision->actingUser);
		} catch (Throwable $e) {
			$this->logger->error(
				'Could not reverse the refused skip on relation {relation}: {message}',
				['relation' => $decision->relationId(), 'message' => $e->getMessage(), 'exception' => $e]
			);
		}
	}//end reverse()

	/**
	 * Send one notification to the acting user; a missing user or a failing send is logged, never thrown.
	 *
	 * @param SkipDecision                              $decision The decision the notification is about.
	 * @param array{0: string, 1: array<string, string>} $subject  One of the SUBJECT_ constants and its parameters.
	 *
	 * @return void
	 */
	private function notify(SkipDecision $decision, array $subject): void {
		if ($decision->actingUser === null) {
			$this->logger->warning('No acting user on relation {relation}, so nobody is told.', ['relation' => $decision->relationId()]);
			return;
		}

		try {
			$this->notifications->notify($this->build(decision: $decision, subject: $subject));
		} catch (Throwable $e) {
			$this->logger->warning(
				'A skip decision notification could not be sent: {message}',
				['relation' => $decision->relationId(), 'message' => $e->getMessage()]
			);
		}
	}//end notify()

	/**
	 * Build the notification for the acting user.
	 *
	 * @param SkipDecision                              $decision The decision, with an acting user.
	 * @param array{0: string, 1: array<string, string>} $subject  The subject and its parameters.
	 *
	 * @return INotification The notification, not yet sent.
	 */
	private function build(SkipDecision $decision, array $subject): INotification {
		return $this->notifications->createNotification()
			->setApp(AppIdentity::APP_ID)
			->setUser((string)$decision->actingUser?->getUID())
			->setDateTime($this->time->getDateTime())
			->setObject('entityRelation', $decision->relationId())
			->setSubject($subject[0], $subject[1]);
	}//end build()
}//end class
