<?php

/**
 * Filinq Metrics Engine Factory
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Builds OpenRegister's AppHost `MetricsEngine` explicitly from the server
 * container. OpenRegister's own MetricsEngine factory is registered under the
 * `openregister` app container and is not visible here, so the engine and each
 * of its metric sources are resolved by hand. Extracted from `Application`.
 *
 * ⚠️ Every OpenRegister class name in this file is a STRING resolved inside the
 * method body, and `build()` returns `object` rather than `MetricsEngine`. That
 * is deliberate. Filinq does not declare `<app>openregister</app>`, so an
 * admin can run it with OpenRegister absent; a return type is resolved when the
 * method is invoked, and an `use` import is one refactor away from becoming a
 * class-declaration-time reference. Keeping the file free of both means nothing
 * here can fatal while OpenRegister is missing — the caller simply never gets
 * an engine and MetricsController degrades to 503. See filinq#369 /
 * decidesk#377.
 *
 * @category  AppInfo
 * @package   OCA\Filinq\AppInfo
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/adopt-apphost/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\AppInfo;

use OCP\ICacheFactory;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Constructs the AppHost MetricsEngine from the server container.
 *
 * @category AppInfo
 * @package  OCA\Filinq\AppInfo
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/adopt-apphost/spec.md
 */
class MetricsEngineFactory {
	/**
	 * Build the metrics engine.
	 *
	 * Returns `object`, not the engine's own type — see the file docblock.
	 *
	 * @param ContainerInterface $container The server container.
	 *
	 * @return object The constructed OpenRegister AppHost MetricsEngine.
	 *
	 * @spec openspec/specs/adopt-apphost/spec.md
	 */
	public function build(ContainerInterface $container): object {
		$namespace = '\\OCA\\OpenRegister\\AppHost\\Observability\\';
		$engine = $namespace . 'MetricsEngine';

		return new $engine(
			sources: $this->sources(container: $container),
			renderer: $container->get($namespace . 'PrometheusRenderer'),
			runtime: $this->runtime(container: $container),
			logger: $container->get(LoggerInterface::class)
		);

	}//end build()

	/**
	 * Build the metric sources bundle.
	 *
	 * @param ContainerInterface $container The server container.
	 *
	 * @return object The OpenRegister MetricSources value object.
	 */
	private function sources(ContainerInterface $container): object {
		$namespace = '\\OCA\\OpenRegister\\AppHost\\Observability\\';
		$sources = $namespace . 'MetricSources';

		return new $sources(
			object: $container->get($namespace . 'Source\\ObjectMetricSource'),
			table: $container->get($namespace . 'Source\\TableMetricSource'),
			appConfig: $container->get($namespace . 'Source\\AppConfigMetricSource'),
			provider: $container->get($namespace . 'Source\\ProviderMetricSource')
		);

	}//end sources()

	/**
	 * Build the metrics runtime bundle.
	 *
	 * @param ContainerInterface $container The server container.
	 *
	 * @return object The OpenRegister MetricsRuntime value object.
	 */
	private function runtime(ContainerInterface $container): object {
		$namespace = '\\OCA\\OpenRegister\\AppHost\\Observability\\';
		$runtime = $namespace . 'MetricsRuntime';

		return new $runtime(
			manifestLoader: $container->get($namespace . 'ManifestLoader'),
			cacheFactory: $container->get(ICacheFactory::class),
			config: $container->get(IConfig::class)
		);

	}//end runtime()
}//end class
