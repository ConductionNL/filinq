<?php

/**
 * Bootstrap file for standalone PHPUnit tests (no Nextcloud server required)
 *
 * @category Test
 * @package  OCA\Filinq\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

define('PHPUNIT_RUN', 1);

require_once __DIR__ . '/../vendor/autoload.php';

// THE OpenRegister CONTRACT INTERFACES, OPTED INTO RATHER THAN AUTOLOADED.
//
// conduction/hydra-gates claims `OCA\OpenRegister\Contract\` as a RUNTIME psr-4
// prefix, so consumers get these interfaces implicitly. That prefix is LONGER
// than openregister's own `OCA\OpenRegister\` -> `lib/`, and PSR-4 is
// longest-prefix-wins, so whichever app's autoloader registers first defines
// OpenRegister's contract for the whole process (ConductionNL/.github#531).
//
// Required before tests/stubs/OpenRegisterStubs.php, which references the
// contract, so the interface has to exist by then or PHP fatals in the
// bootstrap itself rather than failing a test.
//
// interface_exists() is order-independent — it asks whether the interface is
// RESOLVABLE, not who registered first. Appending a fallback autoloader does
// NOT work: spl_autoload_register appends relative to registration order, and
// that order across independently loaded apps is what nobody controls.
foreach (['ObjectEntityInterface'] as $contract) {
	if (interface_exists('\\OCA\\OpenRegister\\Contract\\' . $contract) === false) {
		$shipped = __DIR__ . '/../vendor/conduction/hydra-gates/hydra-gates/contracts/' . $contract . '.php';
		if (file_exists($shipped) === true) {
			require_once $shipped;
		}
	}
}

// Load global-namespace stubs first (\OC class, etc.).
require_once __DIR__ . '/stubs/GlobalStubs.php';

// Load Nextcloud OCP stubs (no NC server required).
require_once __DIR__ . '/stubs/NextcloudStubs.php';

// OpenRegister's sanitizer value classes, verbatim, and the office sanitizer's public surface.
require_once __DIR__ . '/stubs/OpenRegisterSanitizerStubs.php';

// OpenRegister's EML value classes (email-ingestion).
require_once __DIR__ . '/stubs/OpenRegisterEmlStubs.php';

// OpenRegister's review gate surface (redaction-guarantees-from-the-engine task 3).
require_once __DIR__ . '/stubs/OpenRegisterReviewGateStubs.php';

// Load OCP event-dispatcher contracts before OR stubs that reference them
// (Event / IEventDispatcher / IEventListener). The OCP package ships them
// in vendor/nextcloud/ocp but does not classmap-autoload, so we require
// them by hand to keep the OR stubs file self-contained.
$ocpEventDispatcherDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/EventDispatcher';
if (is_dir($ocpEventDispatcherDir) === true) {
	foreach (['Event.php', 'IEventListener.php', 'IEventDispatcher.php', 'ABroadcastedEvent.php', 'GenericEvent.php'] as $ocpEventFile) {
		$ocpEventPath = $ocpEventDispatcherDir . '/' . $ocpEventFile;
		if (is_file($ocpEventPath) === true) {
			require_once $ocpEventPath;
		}
	}
}

// Load OCP's real AppFramework\Db exception types (DoesNotExistException +
// its IMapperException contract) — CustomDictionaryController /
// CustomDictionaryService (custom-dictionary-recognition) throw/catch the
// real class so a 404 maps correctly; same "real file, not classmapped"
// situation as the EventDispatcher contracts above.
// OCP\DB is deliberately NOT required from vendor/nextcloud/ocp here, unlike the
// contracts above. Its IPreparedStatement::bindValue() defaults the type
// argument to Doctrine\DBAL\ParameterType::STRING and OCP\DB\Exception extends
// a Doctrine base class, but this app ships doctrine/deprecations only — there
// is no doctrine/dbal in vendor. Loading the real file therefore fails at the
// moment PHPUnit tries to create the mock, and RenameDutchColumns CATCHES the
// resulting Throwable, so the failure surfaced as "no shard tables found" —
// a green-looking no-op. The stubs live in NextcloudStubs.php instead.

// The repair-step contracts the step itself implements are plain interfaces
// with no Doctrine dependency, so those come from vendor.
$ocpMigrationDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/Migration';
if (is_dir($ocpMigrationDir) === true) {
	foreach (['IOutput.php', 'IRepairStep.php'] as $ocpMigrationContract) {
		$ocpMigrationPath = $ocpMigrationDir . '/' . $ocpMigrationContract;
		if (is_file($ocpMigrationPath) === true) {
			require_once $ocpMigrationPath;
		}
	}
}

// The real ICrypto contract (reversible-pseudonymization): the key store
// encrypts with it, and a double of the real interface cannot grow a method
// Nextcloud does not have.
$ocpCryptoPath = __DIR__ . '/../vendor/nextcloud/ocp/OCP/Security/ICrypto.php';
if (is_file($ocpCryptoPath) === true && interface_exists('OCP\\Security\\ICrypto') === false) {
	require_once $ocpCryptoPath;
}

// The real contacts manager contract (contract-lifecycle-management): contract
// parties take their names from contacts, and a double of the real interface
// cannot answer a search Nextcloud would not.
// letter-email-sending: CorrespondenceSendService talks to Nextcloud's mailer.
$ocpMailDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/Mail';
if (is_dir($ocpMailDir) === true) {
	foreach (['IAttachment', 'IEMailTemplate', 'IMessage', 'IMailer'] as $ocpMailContract) {
		$ocpMailPath = $ocpMailDir . '/' . $ocpMailContract . '.php';
		if (is_file($ocpMailPath) === true && interface_exists('OCP\\Mail\\' . $ocpMailContract) === false) {
			require_once $ocpMailPath;
		}
	}
}

$ocpContactsPath = __DIR__ . '/../vendor/nextcloud/ocp/OCP/Contacts/IManager.php';
if (is_file($ocpContactsPath) === true && interface_exists('OCP\\Contacts\\IManager') === false) {
	require_once $ocpContactsPath;
}

$ocpDbExceptionDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/AppFramework/Db';
if (is_dir($ocpDbExceptionDir) === true) {
	foreach (['IMapperException.php', 'DoesNotExistException.php'] as $ocpDbFile) {
		$ocpDbPath = $ocpDbExceptionDir . '/' . $ocpDbFile;
		if (is_file($ocpDbPath) === true) {
			require_once $ocpDbPath;
		}
	}
}

// The Flow engine's public contracts and the file / tag events it dispatches
// (flow-operations), read from vendor/nextcloud/ocp on first use. Lazy and
// scoped to these prefixes so nothing NextcloudStubs.php declares is shadowed.
spl_autoload_register(
	static function (string $class): void {
		$prefixes = ['OCP\\WorkflowEngine\\', 'OCP\\Files\\Events\\Node\\', 'OCP\\SystemTag\\MapperEvent', 'OCP\\EventDispatcher\\IWebhookCompatibleEvent'];
		foreach ($prefixes as $prefix) {
			if (str_starts_with($class, $prefix) === true) {
				$path = __DIR__ . '/../vendor/nextcloud/ocp/' . str_replace('\\', '/', $class) . '.php';
				if (is_file($path) === true) {
					require_once $path;
				}

				return;
			}
		}
	}
);

// Load OCP's public system-tag API (files_confidential label consumption,
// files-confidential-labels) — same "real file, not classmapped" situation
// as the EventDispatcher/AppFramework\Db contracts above.
$ocpSystemTagDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/SystemTag';
if (is_dir($ocpSystemTagDir) === true) {
	foreach (['ISystemTag.php', 'TagNotFoundException.php', 'ISystemTagManager.php', 'ISystemTagObjectMapper.php'] as $ocpTagFile) {
		$ocpTagPath = $ocpSystemTagDir . '/' . $ocpTagFile;
		if (is_file($ocpTagPath) === true) {
			require_once $ocpTagPath;
		}
	}
}

// Load OCP's brute-force throttler contract (PortalSigningReceiverController
// registers rejected portal assertions against it) — same "real file, not
// classmapped" situation as the EventDispatcher/AppFramework\Db/SystemTag
// contracts above. Without this, createMock(IThrottler::class) raises
// UnknownTypeException and every test in that class errors out.
$ocpBruteforceDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/Security/Bruteforce';
if (is_dir($ocpBruteforceDir) === true) {
	foreach (['MaxDelayReached.php', 'IThrottler.php'] as $ocpBruteforceFile) {
		$ocpBruteforcePath = $ocpBruteforceDir . '/' . $ocpBruteforceFile;
		if (is_file($ocpBruteforcePath) === true) {
			require_once $ocpBruteforcePath;
		}
	}
}

// Load OCP's session and secure-random contracts (the signer identity rails
// keep an OIDC state and nonce in the signer's session) — same "real file,
// not classmapped" situation as the throttler contract above.
foreach (['ISession.php', 'Security/ISecureRandom.php'] as $ocpSessionFile) {
	$ocpSessionPath = __DIR__ . '/../vendor/nextcloud/ocp/OCP/' . $ocpSessionFile;
	if (is_file($ocpSessionPath) === true && interface_exists('\\OCP\\' . str_replace(['/', '.php'], ['\\', ''], $ocpSessionFile)) === false) {
		require_once $ocpSessionPath;
	}
}

// Load OCP's app data contracts (print jobs keep their PDFs in the app data
// folder) — same "real file, not classmapped" situation as the contracts
// above. NotFoundException and NotPermittedException come from the stubs.
foreach (['Files/SimpleFS/ISimpleFile.php', 'Files/SimpleFS/InMemoryFile.php', 'Files/SimpleFS/ISimpleFolder.php', 'Files/SimpleFS/ISimpleRoot.php', 'Files/IAppData.php'] as $ocpAppDataFile) {
	$ocpAppDataPath = __DIR__ . '/../vendor/nextcloud/ocp/OCP/' . $ocpAppDataFile;
	if (is_file($ocpAppDataPath) === true) {
		require_once $ocpAppDataPath;
	}
}

// Load OCP's file-lock contracts (the agent document-editing session takes an
// ILockManager lock so a document open in Collabora refuses the edit rather
// than losing the human's changes) — same "real file, not classmapped"
// situation as the SystemTag/EventDispatcher contracts above.
// Load OCP's user-manager contract (the nightly upload-fragment reaper sweeps
// every seen user's documents folder, so it type-hints IUserManager) — same
// "real file, not classmapped" situation as the EventDispatcher/SystemTag
// contracts above. UserInterface comes first because IUserManager's docblocks
// and signatures reference it, and without it createMock(IUserManager::class)
// raises UnknownTypeException and every test in the job's class errors out.
$ocpUserDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP';
foreach (['UserInterface.php', 'IUserManager.php'] as $ocpUserFile) {
	$ocpUserPath = $ocpUserDir . '/' . $ocpUserFile;
	if (is_file($ocpUserPath) === true && interface_exists('\\OCP\\IUserManager') === false) {
		require_once $ocpUserPath;
	}
}

// `OCP\Lock\LockedException` — which OwnerLockedException extends — is already
// declared in NextcloudStubs.php above, so it is deliberately NOT required from
// vendor here: doing so is a fatal redeclare, not a no-op.
$ocpLockDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/Files/Lock';
if (is_dir($ocpLockDir) === true) {
	foreach (
		[
			'ILock.php',
			'LockContext.php',
			'ILockProvider.php',
			'ILockManager.php',
			'NoLockProviderException.php',
			'OwnerLockedException.php',
		] as $ocpLockFile
	) {
		$ocpLockPath = $ocpLockDir . '/' . $ocpLockFile;
		if (is_file($ocpLockPath) === true) {
			require_once $ocpLockPath;
		}
	}
}

// Load OCP's admin-settings contracts (Sections\FilinqAdmin implements
// IIconSection; Settings\FilinqAdmin implements IDelegatedSettings, which
// extends ISettings) plus the two collaborators those classes type-hint —
// IInitialState and IURLGenerator. Same "real file, not classmapped"
// situation as the EventDispatcher/SystemTag contracts above: without these,
// merely autoloading either FilinqAdmin class fatals with
// 'Interface "OCP\Settings\IIconSection" not found'.
//
// ISettings::getForm() returns OCP\AppFramework\Http\TemplateResponse, which
// NextcloudStubs.php already declared above; the interface's return type
// therefore resolves to the stub, so the implementing classes stay
// signature-compatible. Requiring it after the stubs is load-bearing.
$ocpSettingsDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP/Settings';
if (is_dir($ocpSettingsDir) === true) {
	foreach (['IIconSection.php', 'ISettings.php', 'IDelegatedSettings.php'] as $ocpSettingsFile) {
		$ocpSettingsPath = $ocpSettingsDir . '/' . $ocpSettingsFile;
		if (is_file($ocpSettingsPath) === true) {
			require_once $ocpSettingsPath;
		}
	}
}

foreach (
	[
		'/../vendor/nextcloud/ocp/OCP/AppFramework/Services/IInitialState.php',
		'/../vendor/nextcloud/ocp/OCP/IURLGenerator.php',
	] as $ocpSettingsCollaborator
) {
	$ocpSettingsCollaboratorPath = __DIR__ . $ocpSettingsCollaborator;
	if (is_file($ocpSettingsCollaboratorPath) === true) {
		require_once $ocpSettingsCollaboratorPath;
	}
}

// Load OpenRegister stubs for mocking.
require_once __DIR__ . '/stubs/OpenRegisterStubs.php';

// OpenRegister's flow-node contract (IFlowNode, RegisterFlowNodesEvent and the
// optional companions). The same file PHPStan and psalm read, so the node is
// tested against the shape the analysers check it against.
if (interface_exists('\\OCA\\OpenRegister\\Service\\Flow\\IFlowNode') === false) {
	require_once __DIR__ . '/stubs/openregister-flow.stub.php';
}

// The watched-folder hand-over event of integriq (scan-intake-from-a-watched-folder):
// integriq's own class when the sibling app sits next to this one, so the
// listener and the contract test run against the real surface; the verbatim
// copy in tests/stubs otherwise.
if (class_exists('\\OCA\\Integriq\\Event\\WatchedFileArrivedEvent') === false) {
	$integriqWatchedFileEvent = __DIR__ . '/../../integriq/lib/Event/WatchedFileArrivedEvent.php';
	if (is_file($integriqWatchedFileEvent) === false) {
		$integriqWatchedFileEvent = __DIR__ . '/stubs/integriq-watched-file.stub.php';
	}

	require_once $integriqWatchedFileEvent;
}

// Shared test-only trait. The composer PSR-4 dev prefix maps
// OCA\Filinq\Tests\ to tests/, which cannot resolve the lower-cased
// tests/unit/ directory segment, so non-test helper classes under tests/unit
// are required explicitly (PHPUnit loads *Test.php files by path).
require_once __DIR__ . '/unit/Service/BuildsAnonymizationService.php';
require_once __DIR__ . '/unit/Service/ReadsAnonymizeOptions.php';
require_once __DIR__ . '/unit/Service/DetectionStates.php';
require_once __DIR__ . '/unit/Service/Ocr/OcrDoubles.php';
require_once __DIR__ . '/unit/Flow/FlowOperationDoubles.php';
require_once __DIR__ . '/unit/Service/Pseudonymisation/PseudonymDoubles.php';
// The real OCP contracts the legal hold notifier implements and uses
// (e-discovery-legal-hold), so its double cannot drift from Nextcloud's.
foreach (['Notification/INotifier', 'Notification/UnknownNotificationException', 'L10N/IFactory'] as $ocpPath) {
	$ocpFile = __DIR__ . '/../vendor/nextcloud/ocp/OCP/' . $ocpPath . '.php';
	$ocpName = 'OCP\\' . str_replace('/', '\\', $ocpPath);
	if (is_file($ocpFile) === true && interface_exists($ocpName) === false && class_exists($ocpName) === false) {
		require_once $ocpFile;
	}
}

require_once __DIR__ . '/unit/Service/LegalHold/FakeLegalHoldService.php';
require_once __DIR__ . '/unit/Service/LegalHold/LegalHoldDoubles.php';

// Batch-state fakes (NullCache / in-memory OpenRegister ObjectService) shared
// by BatchStateServicePersistenceTest and BatchStateRepositoryTest. Same
// "helper class under tests/unit that PSR-4 cannot resolve" situation as above.
require_once __DIR__ . '/unit/Service/BatchStateTestDoubles.php';

// Per-test container mock shared by the two event-listener tests. Same
// "helper class under tests/unit that PSR-4 cannot resolve" situation as above.
require_once __DIR__ . '/unit/EventListener/RegistersContainerServices.php';

// Calls a controller action the way Nextcloud's Dispatcher does. Same
// "helper class under tests/unit that PSR-4 cannot resolve" situation as above.
require_once __DIR__ . '/unit/Support/NextcloudDispatch.php';

// Recording doubles shared by the golden trace tests. Same
// "helper class under tests/unit that PSR-4 cannot resolve" situation as above.
require_once __DIR__ . '/unit/Support/RecordsCalls.php';

// A real review gate over in-memory doubles (anonymization-review-workbench 5.2).
// Same "helper class under tests/unit that PSR-4 cannot resolve" situation as above.
require_once __DIR__ . '/unit/Support/BuildsInMemoryReviewGate.php';

// Subject erasure doubles (erase-a-person-while-the-records-stay); same
// "helper class under tests/unit that PSR-4 cannot resolve" situation as above.
require_once __DIR__ . '/unit/Service/SubjectErasure/SubjectErasureDoubles.php';

// The runtime-generated organisation certificate of the waarmerk tests (no
// PEM or key fixture is committed); same PSR-4 situation as above.
require_once __DIR__ . '/unit/Service/Waarmerk/WaarmerkKeyPair.php';

// The veraPDF service over the recorded veraPDF (tests/fixtures/verapdf).
require_once __DIR__ . '/unit/Service/VeraPdf/VeraPdfDoubles.php';
require_once __DIR__ . '/unit/Service/Conversion/DiskLikeSofficeRunner.php';

// The real OCP share contracts the domain folder gateway reads and writes
// group access through.
foreach (['Share/IShare', 'Share/IManager'] as $ocpPath) {
	$ocpFile = __DIR__ . '/../vendor/nextcloud/ocp/OCP/' . $ocpPath . '.php';
	$ocpName = 'OCP\\' . str_replace('/', '\\', $ocpPath);
	if (is_file($ocpFile) === true && interface_exists($ocpName) === false) {
		require_once $ocpFile;
	}
}

// The real OCP file node events and system tag contracts the PDF/UA attach
// listener, its job and the verdict tagger use (pdfua-verapdf-matterhorn).
foreach (
	[
		'EventDispatcher/IWebhookCompatibleEvent',
		'EventDispatcher/JsonSerializer',
		'Files/Events/Node/AbstractNodeEvent',
		'Files/Events/Node/NodeCreatedEvent',
		'Files/Events/Node/NodeWrittenEvent',
		'SystemTag/ISystemTag',
		'SystemTag/ISystemTagManager',
		'SystemTag/ISystemTagObjectMapper',
		'SystemTag/TagNotFoundException',
		'SystemTag/TagAlreadyExistsException',
	] as $ocpPath
) {
	$ocpFile = __DIR__ . '/../vendor/nextcloud/ocp/OCP/' . $ocpPath . '.php';
	$ocpName = 'OCP\\' . str_replace('/', '\\', $ocpPath);
	if (is_file($ocpFile) === true && class_exists($ocpName) === false && interface_exists($ocpName) === false) {
		require_once $ocpFile;
	}
}

// Any other OCP interface (OCP\Mail\IMailer, ...) from the OCP package, which
// does not classmap-autoload. Only reached for a class no stub above declared.
spl_autoload_register(static function (string $class): void {
	if (str_starts_with($class, 'OCP\\') === false) {
		return;
	}

	$file = __DIR__ . '/../vendor/nextcloud/ocp/' . str_replace('\\', '/', $class) . '.php';
	if (is_file($file) === true) {
		require_once $file;
	}
});

// OpenRegister's object-service option objects, from main, when OpenRegister itself is absent.
spl_autoload_register(
	static function (string $class): void {
		$prefix = 'OCA\\OpenRegister\\Kernel\\Contracts\\Value\\';
		if (str_starts_with($class, $prefix) === true) {
			$file = __DIR__ . '/stubs/OpenRegister/Kernel/Contracts/Value/' . substr($class, strlen($prefix)) . '.php';
			if (is_file($file) === true) {
				require_once $file;
			}
		}
	}
);
