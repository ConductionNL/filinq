<?php

/**
 * AppHost observability manifest parity test.
 *
 * Locks the declarative `observability` block in src/manifest.json against the
 * behaviour of the bespoke HealthController / MetricsController / MetricsCollector
 * that it replaced (deleted in build/adopt-apphost-2026-06-16). The generic
 * OpenRegister AppHost controllers consume this block to serve /api/health and
 * /api/metrics; this test guards the contract filinq hands the engine so a
 * future manifest edit cannot silently drop a metric or health check.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppHost;

use PHPUnit\Framework\TestCase;

/**
 * Parity guard for the manifest observability block.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\AppHost
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ObservabilityManifestParityTest extends TestCase {
	/**
	 * Decoded manifest.json.
	 *
	 * @var array<string, mixed>
	 */
	private array $manifest = [];

	/**
	 * Load and decode the bundled manifest.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$path = __DIR__ . '/../../../src/manifest.json';
		$this->assertFileExists($path, 'src/manifest.json must exist');
		$raw = file_get_contents($path);
		$this->assertIsString($raw);
		$decoded = json_decode($raw, associative: true);
		$this->assertIsArray($decoded, 'manifest.json must be valid JSON');
		$this->manifest = $decoded;

	}//end setUp()

	/**
	 * The observability block exists and exposes a health + metrics section.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md
	 */
	public function testObservabilityBlockPresent(): void {
		$this->assertArrayHasKey('observability', $this->manifest);
		$observability = $this->manifest['observability'];
		$this->assertArrayHasKey('health', $observability);
		$this->assertArrayHasKey('metrics', $observability);

	}//end testObservabilityBlockPresent()

	/**
	 * Health parity: ADR-006 status-code policy + the database (critical) and
	 * openregister (degraded) checks the bespoke HealthController ran.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md
	 */
	public function testHealthChecksMatchBespokeBehaviour(): void {
		$health = $this->manifest['observability']['health'];
		$this->assertSame('adr006', $health['statusCodePolicy']);

		$byId = [];
		foreach ($health['checks'] as $check) {
			$byId[$check['id']] = $check;
		}

		$this->assertArrayHasKey('database', $byId);
		$this->assertSame('database', $byId['database']['type']);
		$this->assertSame('critical', $byId['database']['severity']);

		// The old controller set status=degraded (not error) when OpenRegister
		// was missing — reproduced here as an orAvailable check at degraded
		// severity.
		$this->assertArrayHasKey('openregister', $byId);
		$this->assertSame('orAvailable', $byId['openregister']['type']);
		$this->assertSame('degraded', $byId['openregister']['severity']);

	}//end testHealthChecksMatchBespokeBehaviour()

	/**
	 * Metrics parity: the four declared metrics reproduce the bespoke
	 * MetricsController output (engine prepends implicit info/up). Names are
	 * unprefixed in the manifest; the engine renders them as filinq_*.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-16-adopt-apphost/tasks.md
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-document-count-metric
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-template-count-metric
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-pdf-generation-counter
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-anonymization-counter
	 */
	public function testMetricsMatchBespokeOutput(): void {
		$metrics = $this->manifest['observability']['metrics'];

		$byName = [];
		foreach ($metrics as $metric) {
			$byName[$metric['name']] = $metric;
		}

		$expected = [
			'documents_total' => ['type' => 'gauge',   'kind' => 'objectCount', 'schema' => 'managedDocument'],
			'templates_total' => ['type' => 'gauge',   'kind' => 'objectCount', 'schema' => 'template'],
			'pdf_generations_total' => ['type' => 'counter', 'kind' => 'appConfig',   'key' => 'pdf_generations_total'],
			'anonymizations_total' => ['type' => 'counter', 'kind' => 'appConfig',   'key' => 'anonymizations_total'],
		];

		foreach ($expected as $name => $spec) {
			$this->assertArrayHasKey($name, $byName, $name . ' metric must be declared');
			$this->assertSame($spec['type'], $byName[$name]['type'], $name . ' type');
			$this->assertSame($spec['kind'], $byName[$name]['source']['kind'], $name . ' source kind');

			if (isset($spec['schema']) === true) {
				$this->assertSame($spec['schema'], $byName[$name]['source']['schema'], $name . ' schema slug');
			}

			if (isset($spec['key']) === true) {
				$this->assertSame($spec['key'], $byName[$name]['source']['key'], $name . ' appConfig key');
			}
		}

		// No extra metrics beyond the four that had bespoke parity.
		$this->assertCount(4, $byName, 'exactly the four parity metrics are declared');

	}//end testMetricsMatchBespokeOutput()
	/**
	 * Every declared metric carries the help text and the type the engine renders as its
	 * `# HELP` and `# TYPE` lines, and the type is one Prometheus knows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-metrics-include-help-and-type-annotations
	 */
	public function testEveryMetricDeclaresHelpAndAPrometheusType(): void {
		$metrics = $this->manifest['observability']['metrics'];
		$this->assertNotEmpty($metrics);

		foreach ($metrics as $metric) {
			$name = (string)($metric['name'] ?? '');
			$this->assertMatchesRegularExpression('/^[a-z_][a-z0-9_]*$/', $name, 'metric name must be a Prometheus name');
			$this->assertIsString($metric['help'] ?? null, $name . ' needs a help text');
			$this->assertNotSame('', trim($metric['help']), $name . ' needs a non-empty help text');
			$this->assertContains($metric['type'] ?? null, ['gauge', 'counter', 'histogram'], $name . ' type');
		}

	}//end testEveryMetricDeclaresHelpAndAPrometheusType()

	/**
	 * Health severity mapping: a failing critical check reports `error`, a failing
	 * degraded check reports `degraded`, and the two checks the spec names are the
	 * only ones declared, so a healthy install reports both as `ok`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-healthy-application
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-degraded-state
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-error-state
	 */
	public function testHealthSeverityMapsToTheThreeStatusesOfTheSpec(): void {
		$checks = $this->manifest['observability']['health']['checks'];

		$severityById = [];
		foreach ($checks as $check) {
			$severityById[$check['id']] = $check['severity'];
		}

		// Healthy: exactly the database and openregister checks are reported.
		$this->assertSame(['database', 'openregister'], array_keys($severityById));
		// Error: the database is the only critical check, so it alone yields `error`.
		$this->assertSame(['database'], array_keys(array_filter($severityById, static fn (string $severity): bool => $severity === 'critical')));
		// Degraded: an unavailable OpenRegister must not take the status past `degraded`.
		$this->assertSame('degraded', $severityById['openregister']);

	}//end testHealthSeverityMapsToTheThreeStatusesOfTheSpec()

	/**
	 * Both endpoints are routed: metrics at `api/metrics` and health at `api/health`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-retrieve-metrics
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-healthy-application
	 */
	public function testMetricsAndHealthEndpointsAreRouted(): void {
		$routes = (string)file_get_contents(__DIR__ . '/../../../appinfo/routes.php');

		$this->assertMatchesRegularExpression("/'name' => 'metrics#index', 'url' => '\\/?api\\/metrics', 'verb' => 'GET'/", $routes);
		$this->assertMatchesRegularExpression("/'name' => 'health#index', 'url' => '\\/?api\\/health', 'verb' => 'GET'/", $routes);

	}//end testMetricsAndHealthEndpointsAreRouted()
}//end class
