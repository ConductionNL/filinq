<?php
/**
 * Renders the notifications about a skip decision that is not in force.
 *
 * @category  Notification
 * @package   OCA\Filinq\Notification
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Notification;

use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Service\SkipDecisionFailures;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Turns a reversed-skip or retry notification into text in the recipient's language.
 *
 * @spec openspec/specs/consent-management/spec.md
 */
class SkipDecisionNotifier implements INotifier {

	/**
	 * The subjects this notifier renders.
	 *
	 * @var list<string>
	 */
	private const SUBJECTS = [SkipDecisionFailures::SUBJECT_REVERSED, SkipDecisionFailures::SUBJECT_RETRY];

	/**
	 * Constructor.
	 *
	 * @param IFactory      $l10nFactory Translations per language.
	 * @param IURLGenerator $urls        For the absolute icon.
	 */
	public function __construct(
		private readonly IFactory $l10nFactory,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * Render a skip decision notification.
	 *
	 * @param INotification $notification The notification.
	 * @param string        $languageCode The recipient's language.
	 *
	 * @return INotification The rendered notification.
	 *
	 * @throws UnknownNotificationException When it is not ours.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== AppIdentity::APP_ID || in_array($notification->getSubject(), self::SUBJECTS, true) === false) {
			throw new UnknownNotificationException();
		}

		$text = $this->textOf(notification: $notification, l10n: $this->l10nFactory->get(AppIdentity::APP_ID, $languageCode));

		return $notification->setParsedSubject($text)
			->setIcon($this->urls->getAbsoluteURL($this->urls->imagePath(AppIdentity::APP_ID, 'app-dark.svg')));
	}//end prepare()

	/**
	 * The sentence a notification reads: the entity and the rule for a reversal, the retry otherwise.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l10n         The recipient's translations.
	 *
	 * @return string The sentence.
	 */
	private function textOf(INotification $notification, IL10N $l10n): string {
		if ($notification->getSubject() !== SkipDecisionFailures::SUBJECT_REVERSED) {
			return $l10n->t(
				'The publication consent request could not be created. Your decision to keep this entity unredacted stands: switch it off and on again to retry.'
			);
		}

		$parameters = $notification->getSubjectParameters();

		return $l10n->t(
			'"%1$s" cannot be published unredacted: prohibition rule "%2$s" applies, so it will be anonymised after all.',
			[(string)($parameters['entity'] ?? ''), (string)($parameters['rule'] ?? '')]
		);
	}//end textOf()

	/**
	 * The notifier name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function getName(): string {
		return $this->l10nFactory->get(AppIdentity::APP_ID)->t('Anonymisation decisions');
	}//end getName()

	/**
	 * The notifier id.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function getID(): string {
		return AppIdentity::APP_ID . '-skip-decision';
	}//end getID()
}//end class
