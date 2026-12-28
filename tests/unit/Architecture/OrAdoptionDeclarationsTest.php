<?php

/**
 * Architecture test: the OpenRegister annotations filinq relies on are declared
 * in the shipped register, and the code leaves the work to them
 * (filinq-or-adoption).
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Architecture
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/filinq-or-adoption/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Filinq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What the shipped register declares for lifecycles, archival, calculations and
 * notifications, and what the code that writes those objects does and does not do.
 *
 * @coversNothing
 */
class OrAdoptionDeclarationsTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);

	}//end root()

	/**
	 * A schema of the shipped register.
	 *
	 * @param string $name The schema name.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(string $name): array {
		$register = json_decode((string) file_get_contents(self::root() . '/lib/Settings/filinq_register.json'), true);

		return $register['components']['schemas'][$name];

	}//end schema()

	/**
	 * A source file of the app, without its comments.
	 *
	 * @param string $path The path below the app root.
	 *
	 * @return string
	 */
	private static function code(string $path): string {
		$code = '';
		foreach (token_get_all((string) file_get_contents(self::root() . '/' . $path)) as $token) {
			if (is_array($token) === true && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) === true) {
				continue;
			}

			if (is_array($token) === true) {
				$token = $token[1];
			}

			$code .= $token;
		}

		return $code;

	}//end code()

	/**
	 * Evaluate the small expression language of x-openregister-calculations
	 * (if, gt, coalesce, prop, lit and division) against an object.
	 *
	 * @param mixed                $expression The expression.
	 * @param array<string, mixed> $object     The object's properties.
	 *
	 * @return mixed
	 */
	private static function evaluate(mixed $expression, array $object): mixed {
		if (is_array($expression) === false || array_is_list($expression) === true) {
			return $expression;
		}

		$operator = array_key_first($expression);
		$operand  = $expression[$operator];

		return match ($operator) {
			'lit' => $operand,
			'prop' => $object[$operand] ?? null,
			'coalesce' => self::evaluate(expression: $operand[0], object: $object) ?? self::evaluate(expression: $operand[1], object: $object),
			'gt' => self::evaluate(expression: $operand[0], object: $object) > self::evaluate(expression: $operand[1], object: $object),
			'/' => self::evaluate(expression: $operand[0], object: $object) / self::evaluate(expression: $operand[1], object: $object),
			'if' => self::evaluate(expression: $operand[(int) (self::evaluate(expression: $operand[0], object: $object) !== true) + 1], object: $object),
		};

	}//end evaluate()

	/**
	 * The batch correspondence job declares its five states and the job writes them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-batch-correspondence-job-declares-its-states
	 */
	public function testTheBatchCorrespondenceJobDeclaresAndWritesItsStates(): void {
		$lifecycle = self::schema(name: 'batchCorrespondenceJob')['x-openregister-lifecycle'];

		$this->assertSame('status', $lifecycle['field']);
		$this->assertSame('pending', $lifecycle['initial']);
		$this->assertSame(['pending', 'processing', 'success', 'error', 'completed'], array_keys($lifecycle['states']));

		$job = self::code(path: 'lib/BackgroundJob/BatchCorrespondenceJob.php');
		$this->assertStringContainsString("progress(status: 'processing')", $job);
		$this->assertStringContainsString("progress(status: 'completed')", $job);
		$this->assertStringContainsString("'status' => 'success'", $job);
		$this->assertStringContainsString("'status' => 'error'", $job);

	}//end testTheBatchCorrespondenceJobDeclaresAndWritesItsStates()

	/**
	 * The signing request and the signing session declare their states, and both
	 * providers open a session as pending.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-signing-request-declares-its-states
	 */
	public function testTheSigningSchemasDeclareTheirStates(): void {
		$this->assertSame(
			['DRAFT', 'PENDING', 'IN_PROGRESS', 'COMPLETED', 'DECLINED', 'EXPIRED', 'CANCELLED'],
			array_keys(self::schema(name: 'signingRequest')['x-openregister-lifecycle']['states'])
		);
		$this->assertSame(
			['pending', 'in_progress', 'completed', 'cancelled', 'expired'],
			array_keys(self::schema(name: 'signingSession')['x-openregister-lifecycle']['states'])
		);

		foreach (['NativeSigningProvider', 'ValidSignProvider'] as $provider) {
			$this->assertStringContainsString(
				"'status' => 'pending'",
				self::code(path: 'lib/Service/Signing/' . $provider . '.php'),
				$provider . ' must open a signing session as pending'
			);
		}

	}//end testTheSigningSchemasDeclareTheirStates()

	/**
	 * The batch job and the case-system delivery put a role on their transitions,
	 * so OpenRegister refuses those transitions to anyone without it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-a-transition-may-require-a-role
	 */
	public function testTransitionsDeclareTheRoleTheyRequire(): void {
		foreach (self::schema(name: 'batchCorrespondenceJob')['x-openregister-lifecycle']['transitions'] as $name => $transition) {
			$this->assertSame('system', $transition['requiresRole'] ?? null, 'batchCorrespondenceJob transition ' . $name);
		}

		$delivery = self::schema(name: 'caseSystemDelivery')['x-openregister-lifecycle']['transitions'];
		$this->assertSame('system', $delivery['writeBack']['requiresRole']);
		$this->assertSame('system', $delivery['fail']['requiresRole']);
		$this->assertSame('admin', $delivery['retry']['requiresRole']);

	}//end testTransitionsDeclareTheRoleTheyRequire()

	/**
	 * Retention differs per record category.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-retention-varies-by-category
	 */
	public function testRetentionVariesByCategory(): void {
		$expected = [
			'batchCorrespondenceJob' => 'P1Y',
			'subjectErasureRequest'  => 'P5Y',
			'anonymizationLink'      => 'P7Y',
			'signingRequest'         => 'P10Y',
		];

		foreach ($expected as $name => $duration) {
			$this->assertSame($duration, self::schema(name: $name)['x-openregister-archival']['retention']['default'], $name);
		}

	}//end testRetentionVariesByCategory()

	/**
	 * The batch error and success rates are calculations over the counts, and 0
	 * when the batch has no recipients.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-batch-rates-are-calculations
	 */
	public function testTheBatchRatesAreCalculations(): void {
		$calculations = self::schema(name: 'batchCorrespondenceJob')['x-openregister-calculations'];
		$batch        = ['recipientCount' => 8, 'errorCount' => 2, 'completedCount' => 6];

		$this->assertEqualsWithDelta(0.25, self::evaluate(expression: $calculations['errorRate']['expression'], object: $batch), 0.0001);
		$this->assertEqualsWithDelta(0.75, self::evaluate(expression: $calculations['successRate']['expression'], object: $batch), 0.0001);

		$empty = ['recipientCount' => 0, 'errorCount' => 0, 'completedCount' => 0];
		$this->assertSame(0, self::evaluate(expression: $calculations['errorRate']['expression'], object: $empty));
		$this->assertSame(0, self::evaluate(expression: $calculations['successRate']['expression'], object: []));

	}//end testTheBatchRatesAreCalculations()

	/**
	 * Signing completion is announced by the schema's scheduled trigger, and the
	 * signing services send no notification themselves.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-signing-completion-is-announced-from-the-schema
	 */
	public function testSigningCompletionIsAnnouncedFromTheSchema(): void {
		$notification = self::schema(name: 'signingRequest')['x-openregister-notifications']['signingCompleted'];

		$this->assertSame('scheduled', $notification['trigger']['type']);
		$this->assertSame(['status' => 'COMPLETED'], $notification['trigger']['filter']);
		$this->assertContains(['kind' => 'field', 'field' => 'initiatorUserId'], $notification['recipients']);

		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::root() . '/lib/Service/Signing'));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$code = self::code(path: substr($file->getPathname(), strlen(self::root()) + 1));
			$this->assertStringNotContainsString('OCP\\Notification', $code, $file->getFilename() . ' must not send notifications itself');
		}

	}//end testSigningCompletionIsAnnouncedFromTheSchema()

	/**
	 * The anonymization batch is an OpenRegister object, and the repository that
	 * stores it does not use a cache.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-or-adoption/spec.md#scenario-batch-state-is-an-object-not-a-cache-entry
	 */
	public function testTheBatchStateIsAnObjectNotACacheEntry(): void {
		$properties = array_keys(self::schema(name: 'anonymizationBatch')['properties']);
		foreach (['status', 'totalFiles', 'documents', 'filesSucceeded', 'filesFailed'] as $property) {
			$this->assertContains($property, $properties);
		}

		$repository = self::code(path: 'lib/Service/BatchStateRepository.php');
		$this->assertStringNotContainsString('ICache', $repository);
		$this->assertStringContainsString('anonymizationBatch', (string) file_get_contents(self::root() . '/lib/Service/BatchStateRepository.php'));

	}//end testTheBatchStateIsAnObjectNotACacheEntry()
}//end class
