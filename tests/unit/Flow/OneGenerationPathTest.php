<?php

/**
 * The flow node and the command event share one generation path.
 *
 * Both run over one REAL DocumentGenerationRequestService whose DocumentService
 * records every generateFromTemplate() call, so the test compares what each path
 * hands the renderer rather than trusting that both call the same service.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Flow;

use OCA\Filinq\Event\DocumentGenerationRequestedEvent;
use OCA\Filinq\EventListener\DocumentGenerationRequestedListener;
use OCA\Filinq\Flow\GenerateDocumentNode;
use OCA\Filinq\Service\DocumentGenerationRequestService;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\DocumentService;
use OCA\Filinq\Service\Support\TemplateLookup;
use OCA\Filinq\Service\TemplateRenderer;
use OCA\Filinq\Service\TemplateService;
use OCA\Filinq\Service\TemplateSlugResolver;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The node and the event reach DocumentService::generateFromTemplate() alike.
 */
class OneGenerationPathTest extends TestCase {

	/**
	 * The arguments of every generateFromTemplate() call, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	/**
	 * One request service over a recording DocumentService.
	 *
	 * @return DocumentGenerationRequestService The service both paths share.
	 */
	private function service(): DocumentGenerationRequestService {
		$documents = $this->createMock(DocumentService::class);
		$documents->method('buildOutputTargetPath')->willReturn('DocuDesk/dossiq');
		$documents->method('generateFromTemplate')->willReturnCallback(
			function (string $templateId, array $template, array $dataRefs, array $options): array {
				$this->calls[] = ['templateId' => $templateId, 'template' => $template, 'dataRefs' => $dataRefs, 'options' => $options];
				return [
					'content' => '%PDF',
					'html' => '<p>x</p>',
					'format' => 'pdf',
					'metadata' => [],
					'warnings' => [],
					'output' => [
						'mode' => 'files',
						'fileId' => 7,
						'path' => '/behandelaar/files/DocuDesk/dossiq/case-1/Besluit.pdf',
						'name' => 'Besluit.pdf',
						'size' => 9,
					],
				];
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new DocumentGenerationRequestService(
			lookup: new TemplateLookup(templates: $this->createMock(TemplateService::class), slugs: $this->createMock(TemplateSlugResolver::class)),
			documents: $documents,
			renderer: $this->createMock(TemplateRenderer::class),
			objectResolver: $this->createMock(DocumentObjectServiceResolver::class),
			userSession: $session,
			eventDispatcher: $this->createMock(IEventDispatcher::class)
		);
	}//end service()

	/**
	 * The same request through the node and through the event gives the renderer
	 * the same template, data references and options.
	 *
	 * @return void
	 */
	public function testTheNodeAndTheEventBehaveTheSame(): void {
		$service = $this->service();
		$request = ['template' => 'Besluit voor {{ title }}', 'filename' => 'Besluit', 'metadata' => ['informatieobjecttype' => 'besluit']];
		$object  = ['register' => 'zaken', 'schema' => 'case', 'id' => 'case-1'];

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$node = new GenerateDocumentNode(generator: $service, urls: $this->createMock(IURLGenerator::class), l10n: $l10n);
		$node->execute(
			new FlowNodeCall(
				items: [['json' => ['title' => 'Aanvraag', '@self' => $object]]],
				config: ($request + ['requestingApp' => 'dossiq']),
				context: []
			)
		);

		$event = new DocumentGenerationRequestedEvent(
			request: ($request + ['data' => ['title' => 'Aanvraag', '@self' => $object], 'object' => $object]),
			requestingApp: 'dossiq'
		);
		(new DocumentGenerationRequestedListener(generator: $service, logger: $this->createMock(LoggerInterface::class)))->handle($event);

		$this->assertTrue(condition: $event->isHandled(), message: (string) $event->getError());
		$this->assertCount(expectedCount: 2, haystack: $this->calls);
		$this->assertSame(expected: $this->calls[0], actual: $this->calls[1]);
		$this->assertSame(expected: 'Besluit voor {{ title }}', actual: $this->calls[0]['template']['content']);
		$this->assertSame(expected: 'Aanvraag', actual: $this->calls[0]['options']['adHocData']['title']);
	}//end testTheNodeAndTheEventBehaveTheSame()
}//end class
