<?php

/**
 * Filinq Flow Node Listener
 *
 * Presents Filinq's flow steps to OpenRegister's flow engine. OpenRegister
 * owns the engine (ADR-065) and dispatches RegisterFlowNodesEvent when it
 * needs the node catalogue; Filinq answers by registering what it can do,
 * which is generate documents (ADR-075).
 *
 * Nodes are resolved from a class-string list, so adding one stays one line.
 * A node that cannot be constructed is logged and skipped rather than
 * aborting the loop: a missing node is visible (the editor does not offer
 * it), a failed registration of all of them is not.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-filinq-registers-its-node-and-still-boots-without-openregister
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Flow;

use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers Filinq's nodes on OpenRegister's flow catalogue.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-filinq-registers-its-node-and-still-boots-without-openregister
 */
class FilinqFlowNodeListener implements IEventListener {

	/**
	 * The nodes Filinq contributes.
	 *
	 * @var array<int, class-string>
	 */
	private const NODES = [
		GenerateDocumentNode::class,
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves each node.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Register the Filinq nodes on the catalogue.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-filinq-registers-its-node-and-still-boots-without-openregister
	 */
	public function handle(Event $event): void {
		if (($event instanceof RegisterFlowNodesEvent) === false) {
			return;
		}

		foreach (self::NODES as $declared) {
			$node = $this->buildNode(nodeClass: $this->classToRegister(nodeClass: $declared));
			if ($node !== null) {
				$event->registerNode($node);
			}
		}
	}//end handle()

	/**
	 * Build one node, or log why it cannot be built and answer null.
	 *
	 * @param string $nodeClass The class to build.
	 *
	 * @return object|null The node, null when the container cannot build it.
	 */
	private function buildNode(string $nodeClass): ?object {
		try {
			return $this->container->get($nodeClass);
		} catch (Throwable $e) {
			$this->logger->warning(
				'filinq: flow node ' . $nodeClass . ' could not be registered: ' . $e->getMessage(),
				['app' => 'filinq']
			);
			return null;
		}
	}//end buildNode()

	/**
	 * The class to register for a declared node: the directly invokable
	 * variant of the generate-document node where OpenRegister knows direct
	 * invocation, the declared class otherwise.
	 *
	 * @param string $nodeClass The declared node class.
	 *
	 * @return string The class to build.
	 *
	 * @spec openspec/changes/archive/2026-11-17-generate-document-runs-directly-on-an-object/specs/flow-document-generation/spec.md#requirement-the-generate-document-step-can-be-run-directly-on-one-object
	 */
	private function classToRegister(string $nodeClass): string {
		if ($nodeClass === GenerateDocumentNode::class && $this->directInvocationAvailable() === true) {
			return DirectGenerateDocumentNode::class;
		}

		return $nodeClass;
	}//end classToRegister()

	/**
	 * Whether the installed OpenRegister offers direct node invocation.
	 *
	 * Asked by name, so the interface is never autoloaded where it is missing.
	 *
	 * @return bool True when the interface exists.
	 *
	 * @spec openspec/changes/archive/2026-11-17-generate-document-runs-directly-on-an-object/specs/flow-document-generation/spec.md#requirement-the-generate-document-step-can-be-run-directly-on-one-object
	 */
	protected function directInvocationAvailable(): bool {
		return interface_exists('OCA\\OpenRegister\\Service\\Flow\\IFlowDirectlyInvokable');
	}//end directInvocationAvailable()

	/**
	 * The node classes this listener registers.
	 *
	 * @return array<int, class-string> The node classes.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-filinq-registers-its-node-and-still-boots-without-openregister
	 */
	public static function nodeClasses(): array {
		return self::NODES;
	}//end nodeClasses()
}//end class
