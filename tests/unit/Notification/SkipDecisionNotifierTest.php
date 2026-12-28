<?php
/**
 * Tests for SkipDecisionNotifier.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Notification
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Notification;

use OCA\Filinq\Notification\SkipDecisionNotifier;
use OCA\Filinq\Service\SkipDecisionFailures;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\UnknownNotificationException;
use PHPUnit\Framework\TestCase;

/**
 * SkipDecisionNotifier names the entity and the rule of a reversed skip, and asks for a retry otherwise.
 *
 * @spec openspec/specs/consent-management/spec.md
 */
class SkipDecisionNotifierTest extends TestCase {

	/**
	 * The notifier.
	 *
	 * @return SkipDecisionNotifier The notifier.
	 */
	private function notifier(): SkipDecisionNotifier {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/apps/filinq/img/app-dark.svg');
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example' . $path);

		return new SkipDecisionNotifier(l10nFactory: $factory, urls: $urls);
	}//end notifier()

	/**
	 * A notification.
	 *
	 * @param string       $app     Its app.
	 * @param string       $subject Its subject.
	 * @param \ArrayObject $parsed  Collects what the notifier set.
	 *
	 * @return INotification The notification.
	 */
	private function notification(string $app, string $subject, \ArrayObject $parsed): INotification {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn($app);
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn(['rule' => 'Geen namen van minderjarigen', 'entity' => 'Anneke Jansen']);
		foreach (['setParsedSubject' => 'text', 'setIcon' => 'icon'] as $method => $key) {
			$notification->method($method)->willReturnCallback(
				function (string $value) use ($parsed, $key, $notification): INotification {
					$parsed[$key] = $value;
					return $notification;
				}
			);
		}

		return $notification;
	}//end notification()

	/**
	 * Somebody else's notification is not ours to render.
	 *
	 * @return void
	 */
	public function testAForeignNotificationIsRefused(): void {
		$this->expectException(UnknownNotificationException::class);
		$this->notifier()->prepare($this->notification(app: 'spreed', subject: SkipDecisionFailures::SUBJECT_RETRY, parsed: new \ArrayObject()), 'nl');
	}//end testAForeignNotificationIsRefused()

	/**
	 * Another filinq subject is not ours either.
	 *
	 * @return void
	 */
	public function testAnotherSubjectIsRefused(): void {
		$this->expectException(UnknownNotificationException::class);
		$this->notifier()->prepare($this->notification(app: 'filinq', subject: 'legal_hold_placed', parsed: new \ArrayObject()), 'nl');
	}//end testAnotherSubjectIsRefused()

	/**
	 * A reversed skip names the entity and the prohibition rule.
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-prohibition-rejection-reverses-the-patch
	 *
	 * @return void
	 */
	public function testAReversedSkipNamesTheEntityAndTheRule(): void {
		$parsed = new \ArrayObject();
		$this->notifier()->prepare($this->notification(app: 'filinq', subject: SkipDecisionFailures::SUBJECT_REVERSED, parsed: $parsed), 'nl');

		$this->assertSame(
			'"Anneke Jansen" cannot be published unredacted: prohibition rule "Geen namen van minderjarigen" applies, so it will be anonymised after all.',
			$parsed['text']
		);
		$this->assertSame('https://cloud.example/apps/filinq/img/app-dark.svg', $parsed['icon']);
	}//end testAReversedSkipNamesTheEntityAndTheRule()

	/**
	 * A failed consent request says the decision stands and how to retry.
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-generic-exception-preserves-the-patch
	 *
	 * @return void
	 */
	public function testAFailedRequestAsksForARetry(): void {
		$parsed = new \ArrayObject();
		$this->notifier()->prepare($this->notification(app: 'filinq', subject: SkipDecisionFailures::SUBJECT_RETRY, parsed: $parsed), 'en');

		$this->assertStringContainsString('Your decision to keep this entity unredacted stands', $parsed['text']);
		$this->assertStringContainsString('switch it off and on again to retry', $parsed['text']);
	}//end testAFailedRequestAsksForARetry()
}//end class
