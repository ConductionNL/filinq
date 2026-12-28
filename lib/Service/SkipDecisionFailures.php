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
use OCP\IUser;
use OCP\Notification\IManager;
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
	 * @param mixed                   $relation   The relation in its post-update state.
	 * @param IUser|null              $actingUser The user who set the skip.
	 * @param string                  $entityText The entity's text.
	 * @param PolicyRejectedException $rejection  The refusal, naming the rule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function rejected(mixed $relation, ?IUser $actingUser, string $entityText, PolicyRejectedException $rejection): void {
		$this->logger->warning(
			'Prohibition rule {rule} refused skipping anonymisation of relation {relation}; the skip is reversed.',
			['rule' => $rejection->getRuleName(), 'relation' => self::relationId(relation: $relation)]
		);

		try {
			$this->container->get(self::RELATION_MAPPER)->updateDecisionMetadata($relation, ['skipAnonymization' => false], $actingUser);
		} catch (Throwable $e) {
			$this->logger->error(
				'Could not reverse the refused skip on relation {relation}: {message}',
				['relation' => self::relationId(relation: $relation), 'message' => $e->getMessage(), 'exception' => $e]
			);
		}

		$this->notify(
			relation: $relation,
			actingUser: $actingUser,
			subject: self::SUBJECT_REVERSED,
			parameters: ['rule' => $rejection->getRuleName(), 'entity' => $entityText]
		);
	}//end rejected()

	/**
	 * Ask the acting user to retry a consent request that failed; the skip stands.
	 *
	 * The caller has logged the failure itself.
	 *
	 * @param mixed      $relation   The relation in its post-update state, or null when unknown.
	 * @param IUser|null $actingUser The user who set the skip.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function failed(mixed $relation, ?IUser $actingUser): void {
		$this->notify(relation: $relation, actingUser: $actingUser, subject: self::SUBJECT_RETRY, parameters: []);
	}//end failed()

	/**
	 * Send one notification to the acting user; a missing user or a failing send is logged, never thrown.
	 *
	 * @param mixed                 $relation   The relation the notification is about.
	 * @param IUser|null            $actingUser The recipient.
	 * @param string                $subject    One of the SUBJECT_ constants.
	 * @param array<string, string> $parameters The subject parameters.
	 *
	 * @return void
	 */
	private function notify(mixed $relation, ?IUser $actingUser, string $subject, array $parameters): void {
		if ($actingUser === null) {
			$this->logger->warning('No acting user on relation {relation}, so nobody is told.', ['relation' => self::relationId(relation: $relation)]);
			return;
		}

		try {
			$notification = $this->notifications->createNotification()
				->setApp(AppIdentity::APP_ID)
				->setUser($actingUser->getUID())
				->setDateTime($this->time->getDateTime())
				->setObject('entityRelation', self::relationId(relation: $relation))
				->setSubject($subject, $parameters);
			$this->notifications->notify($notification);
		} catch (Throwable $e) {
			$this->logger->warning(
				'A skip decision notification could not be sent: {message}',
				['relation' => self::relationId(relation: $relation), 'message' => $e->getMessage()]
			);
		}
	}//end notify()

	/**
	 * The relation's id as a string, or "unknown".
	 *
	 * @param mixed $relation The relation.
	 *
	 * @return string The id.
	 */
	private static function relationId(mixed $relation): string {
		if (is_object($relation) === false || method_exists($relation, 'getId') === false) {
			return 'unknown';
		}

		return (string)($relation->getId() ?? 'unknown');
	}//end relationId()
}//end class
