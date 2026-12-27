<?php

/**
 * Bindings of the Kernel contracts to their Service implementations
 *
 * Nextcloud autowires concrete classes but not interfaces, so every contract
 * in OCA\Filinq\Kernel\Contracts that a caller type-hints needs an alias to
 * the class that implements it. The Service component states its own
 * bindings here, so the AppInfo bootstrap does not name each service.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\AccessibleRegenerationServiceInterface;
use OCA\Filinq\Kernel\Contracts\ActivePublicationListInterface;
use OCA\Filinq\Kernel\Contracts\ActiveSigningProviderInterface;
use OCA\Filinq\Kernel\Contracts\AnonymiserBackendStateClientInterface;
use OCA\Filinq\Kernel\Contracts\AnonymizationProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\AnonymizationServiceInterface;
use OCA\Filinq\Kernel\Contracts\AnonymizeRequestServiceInterface;
use OCA\Filinq\Kernel\Contracts\AnsweringRegistrationInterface;
use OCA\Filinq\Kernel\Contracts\BatchAnonymizeServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchExtractionServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchLifecycleServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchReportServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchRoutingInterface;
use OCA\Filinq\Kernel\Contracts\BatchStateServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchUploadServiceInterface;
use OCA\Filinq\Kernel\Contracts\BatchWorkUnitInterface;
use OCA\Filinq\Kernel\Contracts\BridgeApiInterface;
use OCA\Filinq\Kernel\Contracts\BulkSigningRunnerInterface;
use OCA\Filinq\Kernel\Contracts\BulkSigningServiceInterface;
use OCA\Filinq\Kernel\Contracts\CaseArchiveServiceInterface;
use OCA\Filinq\Kernel\Contracts\CaseSystemDeliveredFilesInterface;
use OCA\Filinq\Kernel\Contracts\CaseSystemDeliveryServiceInterface;
use OCA\Filinq\Kernel\Contracts\ClassificationDecisionServiceInterface;
use OCA\Filinq\Kernel\Contracts\ConformanceServiceInterface;
use OCA\Filinq\Kernel\Contracts\ConsentCrudServiceInterface;
use OCA\Filinq\Kernel\Contracts\ConsentServiceInterface;
use OCA\Filinq\Kernel\Contracts\ContractDatesInterface;
use OCA\Filinq\Kernel\Contracts\ContractPartiesInterface;
use OCA\Filinq\Kernel\Contracts\ContractRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\ContractServiceInterface;
use OCA\Filinq\Kernel\Contracts\ContractSigningLinkInterface;
use OCA\Filinq\Kernel\Contracts\ContractTermSuggestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\CorrespondenceSendServiceInterface;
use OCA\Filinq\Kernel\Contracts\CorrespondenceServiceInterface;
use OCA\Filinq\Kernel\Contracts\CurrentCallerInterface;
use OCA\Filinq\Kernel\Contracts\CustomDictionaryAccessGateInterface;
use OCA\Filinq\Kernel\Contracts\CustomDictionaryServiceInterface;
use OCA\Filinq\Kernel\Contracts\DataResolverServiceInterface;
use OCA\Filinq\Kernel\Contracts\DemoDataServiceInterface;
use OCA\Filinq\Kernel\Contracts\DetectionProviderConfigInterface;
use OCA\Filinq\Kernel\Contracts\DigitisationWorklistInterface;
use OCA\Filinq\Kernel\Contracts\DocumentActionAuditInterface;
use OCA\Filinq\Kernel\Contracts\DocumentCheckServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentComparisonServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentCopyServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentDomainServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentDraftServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentFinalityRuleServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentMergeServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentObjectServiceResolverInterface;
use OCA\Filinq\Kernel\Contracts\DocumentReleaseServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentReviewServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentSanitizationServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentShareServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentValidationServiceInterface;
use OCA\Filinq\Kernel\Contracts\DocumentVersionServiceInterface;
use OCA\Filinq\Kernel\Contracts\DomainFolderReconcilerInterface;
use OCA\Filinq\Kernel\Contracts\DomainFolderServiceInterface;
use OCA\Filinq\Kernel\Contracts\DossierManagementServiceInterface;
use OCA\Filinq\Kernel\Contracts\DossierObjectReaderInterface;
use OCA\Filinq\Kernel\Contracts\DownloadAgreementGateInterface;
use OCA\Filinq\Kernel\Contracts\EditorPageSupportInterface;
use OCA\Filinq\Kernel\Contracts\EmailDocumentRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionSettingsInterface;
use OCA\Filinq\Kernel\Contracts\EmlPreviewServiceInterface;
use OCA\Filinq\Kernel\Contracts\EnginePolicyMoveInterface;
use OCA\Filinq\Kernel\Contracts\EntityConsolidationServiceInterface;
use OCA\Filinq\Kernel\Contracts\EntitySearchServiceInterface;
use OCA\Filinq\Kernel\Contracts\ExternalMountValidatorInterface;
use OCA\Filinq\Kernel\Contracts\FieldFillProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\FileListingServiceInterface;
use OCA\Filinq\Kernel\Contracts\FileUploadServiceInterface;
use OCA\Filinq\Kernel\Contracts\FinalDocumentCorrectionServiceInterface;
use OCA\Filinq\Kernel\Contracts\FinalDocumentFailureMapperInterface;
use OCA\Filinq\Kernel\Contracts\FinalDocumentRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\FinalDocumentServiceInterface;
use OCA\Filinq\Kernel\Contracts\FinalDocumentUnfreezeServiceInterface;
use OCA\Filinq\Kernel\Contracts\FinancialExtractionServiceInterface;
use OCA\Filinq\Kernel\Contracts\FlatFileListServiceInterface;
use OCA\Filinq\Kernel\Contracts\FolderBatchServiceInterface;
use OCA\Filinq\Kernel\Contracts\FormatMatrixServiceInterface;
use OCA\Filinq\Kernel\Contracts\GenerationRequestServiceInterface;
use OCA\Filinq\Kernel\Contracts\GenerationSourceObjectInterface;
use OCA\Filinq\Kernel\Contracts\GlAccountSuggestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\HuisstijlWriteGateInterface;
use OCA\Filinq\Kernel\Contracts\InboundClassificationServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntakeAcknowledgementServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntakeDefaultRuleServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntakeDetachmentServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntakeNotificationReachInterface;
use OCA\Filinq\Kernel\Contracts\IntakeOverdueListInterface;
use OCA\Filinq\Kernel\Contracts\IntakePasswordRemovalInterface;
use OCA\Filinq\Kernel\Contracts\IntakeReadingProgressInterface;
use OCA\Filinq\Kernel\Contracts\IntakeRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\IntakeRoutingServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntakeServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntegrityScanServiceInterface;
use OCA\Filinq\Kernel\Contracts\LegalBasesSummaryServiceInterface;
use OCA\Filinq\Kernel\Contracts\LegalBasisProposalServiceInterface;
use OCA\Filinq\Kernel\Contracts\LegalHoldCaseServiceInterface;
use OCA\Filinq\Kernel\Contracts\LegalHoldNotificationsInterface;
use OCA\Filinq\Kernel\Contracts\LibreSignCompletionInterface;
use OCA\Filinq\Kernel\Contracts\LlmDetectionProviderInterface;
use OCA\Filinq\Kernel\Contracts\MailArchiveImportServiceInterface;
use OCA\Filinq\Kernel\Contracts\ManagedHuisstijlInterface;
use OCA\Filinq\Kernel\Contracts\MdtoTransferServiceInterface;
use OCA\Filinq\Kernel\Contracts\MergeJobRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\MetadataServiceInterface;
use OCA\Filinq\Kernel\Contracts\MultiFormatOutputProducerInterface;
use OCA\Filinq\Kernel\Contracts\OcrResultRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\OcrRunServiceInterface;
use OCA\Filinq\Kernel\Contracts\OcrServiceInterface;
use OCA\Filinq\Kernel\Contracts\OfficeSuiteAvailabilityServiceInterface;
use OCA\Filinq\Kernel\Contracts\OfficeSuiteCapabilityServiceInterface;
use OCA\Filinq\Kernel\Contracts\OfficeTemplateServiceInterface;
use OCA\Filinq\Kernel\Contracts\OpenCatalogiPlatformInterface;
use OCA\Filinq\Kernel\Contracts\OpenRegisterResolverInterface;
use OCA\Filinq\Kernel\Contracts\OrganisationSettingsServiceInterface;
use OCA\Filinq\Kernel\Contracts\OutputLayoutMoverInterface;
use OCA\Filinq\Kernel\Contracts\OutputLayoutResolverInterface;
use OCA\Filinq\Kernel\Contracts\OwnFileResolverInterface;
use OCA\Filinq\Kernel\Contracts\PageLayoutServiceInterface;
use OCA\Filinq\Kernel\Contracts\PaperOriginalImportInterface;
use OCA\Filinq\Kernel\Contracts\PartySuggestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\Pdfa3ConversionServiceInterface;
use OCA\Filinq\Kernel\Contracts\PdfConversionServiceInterface;
use OCA\Filinq\Kernel\Contracts\PdfPasswordRemovalServiceInterface;
use OCA\Filinq\Kernel\Contracts\PdfServiceInterface;
use OCA\Filinq\Kernel\Contracts\PdfStampServiceInterface;
use OCA\Filinq\Kernel\Contracts\PdfUaVerdictTaggerInterface;
use OCA\Filinq\Kernel\Contracts\PeriodicDocumentServiceInterface;
use OCA\Filinq\Kernel\Contracts\PersonalDataReportInterface;
use OCA\Filinq\Kernel\Contracts\PolicyCrudServiceInterface;
use OCA\Filinq\Kernel\Contracts\PolicyRetroactiveServiceInterface;
use OCA\Filinq\Kernel\Contracts\PortalConsentActsInterface;
use OCA\Filinq\Kernel\Contracts\PortalSignerActsInterface;
use OCA\Filinq\Kernel\Contracts\PortalSigningDocumentResolverInterface;
use OCA\Filinq\Kernel\Contracts\PostRegisterReaderInterface;
use OCA\Filinq\Kernel\Contracts\PrintJobFileStoreInterface;
use OCA\Filinq\Kernel\Contracts\PrintJobRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\PrintJobServiceInterface;
use OCA\Filinq\Kernel\Contracts\ProcessingCertificateServiceInterface;
use OCA\Filinq\Kernel\Contracts\PseudonymMapServiceInterface;
use OCA\Filinq\Kernel\Contracts\PseudonymRestoreServiceInterface;
use OCA\Filinq\Kernel\Contracts\PublicationAccessInterface;
use OCA\Filinq\Kernel\Contracts\PublicationListComposerInterface;
use OCA\Filinq\Kernel\Contracts\PublicationPipelineServiceInterface;
use OCA\Filinq\Kernel\Contracts\PublicationStoreInterface;
use OCA\Filinq\Kernel\Contracts\ReadableFileResolverInterface;
use OCA\Filinq\Kernel\Contracts\ReceiptCaptureServiceInterface;
use OCA\Filinq\Kernel\Contracts\ReceivedStampServiceInterface;
use OCA\Filinq\Kernel\Contracts\RefusalGroundsLegacyMapInterface;
use OCA\Filinq\Kernel\Contracts\RefusalGroundsResolverInterface;
use OCA\Filinq\Kernel\Contracts\RegistryEnrichmentServiceInterface;
use OCA\Filinq\Kernel\Contracts\RegistrySuggestionDecisionInterface;
use OCA\Filinq\Kernel\Contracts\ReportRenderServiceInterface;
use OCA\Filinq\Kernel\Contracts\SanitizationStatusInterface;
use OCA\Filinq\Kernel\Contracts\ScanBatchRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\ScanBatchServiceInterface;
use OCA\Filinq\Kernel\Contracts\ScanProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\SchemaFieldFillServiceInterface;
use OCA\Filinq\Kernel\Contracts\ScopeRedactionServiceInterface;
use OCA\Filinq\Kernel\Contracts\SealedFileWriterInterface;
use OCA\Filinq\Kernel\Contracts\SeparatorSheetServiceInterface;
use OCA\Filinq\Kernel\Contracts\SessionUserFileInterface;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Kernel\Contracts\SignatureVerificationLinksInterface;
use OCA\Filinq\Kernel\Contracts\SignerAuthSettingsInterface;
use OCA\Filinq\Kernel\Contracts\SignerStepUpServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningAuditServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningCancellationServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningDelegationServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningEnvelopeServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningEvidenceServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningFolderServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningMandateServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningRetentionCheckInterface;
use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningSourceTallyInterface;
use OCA\Filinq\Kernel\Contracts\SigningVerificationServiceInterface;
use OCA\Filinq\Kernel\Contracts\SubjectErasureRunInterface;
use OCA\Filinq\Kernel\Contracts\SubjectErasureServiceInterface;
use OCA\Filinq\Kernel\Contracts\TemplateImportServiceInterface;
use OCA\Filinq\Kernel\Contracts\TemplatePreviewServiceInterface;
use OCA\Filinq\Kernel\Contracts\TemplateServiceInterface;
use OCA\Filinq\Kernel\Contracts\TemplateVersionServiceInterface;
use OCA\Filinq\Kernel\Contracts\TextFragmentServiceInterface;
use OCA\Filinq\Kernel\Contracts\UploadFragmentReaperInterface;
use OCA\Filinq\Kernel\Contracts\UploadPolicyServiceInterface;
use OCA\Filinq\Kernel\Contracts\ValidationProfileResolverInterface;
use OCA\Filinq\Kernel\Contracts\WaarmerkCmsInterface;
use OCA\Filinq\Kernel\Contracts\WaarmerkServiceInterface;
use OCA\Filinq\Kernel\Contracts\WaarmerkSettingsInterface;
use OCA\Filinq\Kernel\Contracts\WaarmerkVerifierInterface;
use OCA\Filinq\Kernel\Contracts\WaitingWorkServiceInterface;
use OCA\Filinq\Kernel\Contracts\WizardServiceInterface;
use OCA\Filinq\Kernel\Contracts\WorkbenchEngineBridgeInterface;
use OCA\Filinq\Service\Audit\DocumentActionAudit;
use OCA\Filinq\Service\BulkSigning\BulkSigningRunner;
use OCA\Filinq\Service\BulkSigning\BulkSigningService;
use OCA\Filinq\Service\Classification\ClassificationDecisionService;
use OCA\Filinq\Service\Contract\ContractDates;
use OCA\Filinq\Service\Contract\ContractParties;
use OCA\Filinq\Service\Contract\ContractRepository;
use OCA\Filinq\Service\Contract\ContractService;
use OCA\Filinq\Service\Contract\ContractSigningLink;
use OCA\Filinq\Service\Contract\ContractTermSuggestionService;
use OCA\Filinq\Service\Conversion\OutputLayoutMover;
use OCA\Filinq\Service\Conversion\OutputLayoutResolver;
use OCA\Filinq\Service\Detection\DetectionProviderConfig;
use OCA\Filinq\Service\Detection\LlmDetectionProvider;
use OCA\Filinq\Service\DossierObjectReader;
use OCA\Filinq\Service\Draft\DocumentDraftService;
use OCA\Filinq\Service\Editing\EditorPageSupport;
use OCA\Filinq\Service\EmailIngestion\EmailDocumentRepository;
use OCA\Filinq\Service\EmailIngestion\EmailIngestionService;
use OCA\Filinq\Service\EmailIngestion\EmailIngestionSettings;
use OCA\Filinq\Service\EntitySearch\EntitySearchService;
use OCA\Filinq\Service\Extraction\ReceiptCaptureService;
use OCA\Filinq\Service\FieldFill\FieldFillProfileService;
use OCA\Filinq\Service\FieldFill\SchemaFieldFillService;
use OCA\Filinq\Service\Grounds\RefusalGroundsLegacyMap;
use OCA\Filinq\Service\Grounds\RefusalGroundsResolver;
use OCA\Filinq\Service\Intake\AnsweringRegistration;
use OCA\Filinq\Service\Intake\IntakeNotificationReach;
use OCA\Filinq\Service\Intake\IntakeOverdueList;
use OCA\Filinq\Service\Intake\IntakePasswordRemoval;
use OCA\Filinq\Service\Intake\IntakeReadingProgress;
use OCA\Filinq\Service\Intake\RegistrySuggestionDecision;
use OCA\Filinq\Service\LegalBasisProposalService;
use OCA\Filinq\Service\LegalHold\LegalHoldCaseService;
use OCA\Filinq\Service\LegalHold\LegalHoldNotifications;
use OCA\Filinq\Service\MailArchive\MailArchiveImportService;
use OCA\Filinq\Service\Ocr\OcrResultRepository;
use OCA\Filinq\Service\Ocr\OcrRunService;
use OCA\Filinq\Service\Office\OfficeSuiteAvailabilityService;
use OCA\Filinq\Service\Office\OfficeSuiteCapabilityService;
use OCA\Filinq\Service\OfficeTemplate\OfficeTemplateService;
use OCA\Filinq\Service\OfficeTemplate\TemplateImportService;
use OCA\Filinq\Service\OfficeTemplate\TextFragmentService;
use OCA\Filinq\Service\Pseudonymisation\PseudonymMapService;
use OCA\Filinq\Service\Pseudonymisation\PseudonymRestoreService;
use OCA\Filinq\Service\Publication\ActivePublicationList;
use OCA\Filinq\Service\Publication\OpenCatalogiPlatform;
use OCA\Filinq\Service\Publication\PublicationAccess;
use OCA\Filinq\Service\Publication\PublicationPipelineService;
use OCA\Filinq\Service\Publication\PublicationStore;
use OCA\Filinq\Service\Redaction\DownloadAgreementGate;
use OCA\Filinq\Service\Redaction\EnginePolicyMove;
use OCA\Filinq\Service\Redaction\PublicationListComposer;
use OCA\Filinq\Service\Reports\PersonalDataReport;
use OCA\Filinq\Service\Review\DocumentReviewService as DocumentCheckService;
use OCA\Filinq\Service\Review\ScopeRedactionService;
use OCA\Filinq\Service\Sanitization\DocumentSanitizationService;
use OCA\Filinq\Service\Sanitization\SanitizationStatus;
use OCA\Filinq\Service\Share\DocumentShareService;
use OCA\Filinq\Service\SignerAuth\SignerAuthSettings;
use OCA\Filinq\Service\SignerAuth\SignerStepUpService;
use OCA\Filinq\Service\Signing\LibreSignCompletion;
use OCA\Filinq\Service\Signing\SigningCancellationService;
use OCA\Filinq\Service\Signing\SigningDelegationService;
use OCA\Filinq\Service\Signing\SigningProviderFactory;
use OCA\Filinq\Service\Signing\SigningRetentionCheck;
use OCA\Filinq\Service\SigningEnvelope\SigningEnvelopeService;
use OCA\Filinq\Service\SubjectErasure\SubjectErasureRun;
use OCA\Filinq\Service\SubjectErasure\SubjectErasureService;
use OCA\Filinq\Service\Validation\ValidationProfileResolver;
use OCA\Filinq\Service\VeraPdf\AccessibleRegenerationService;
use OCA\Filinq\Service\VeraPdf\ConformanceService;
use OCA\Filinq\Service\VeraPdf\PdfUaVerdictTagger;
use OCA\Filinq\Service\Waarmerk\SealedFileWriter;
use OCA\Filinq\Service\Waarmerk\WaarmerkCms;
use OCA\Filinq\Service\Waarmerk\WaarmerkSettings;
use OCA\Filinq\Service\Waarmerk\WaarmerkVerifier;
use OCA\Filinq\Service\Wizard\WizardService;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the Service component's contract bindings.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude Structural wiring, no functional requirement.
 */
final class ContractBindings {

	/**
	 * Contract to implementing class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		AccessibleRegenerationServiceInterface::class  => AccessibleRegenerationService::class,
		ActivePublicationListInterface::class          => ActivePublicationList::class,
		ActiveSigningProviderInterface::class          => SigningProviderFactory::class,
		AnonymiserBackendStateClientInterface::class   => AnonymiserBackendStateClient::class,
		AnonymizationProfileServiceInterface::class    => WooProfileService::class,
		AnonymizationServiceInterface::class           => AnonymizationService::class,
		AnonymizeRequestServiceInterface::class        => AnonymizeRequestService::class,
		AnsweringRegistrationInterface::class          => AnsweringRegistration::class,
		BatchAnonymizeServiceInterface::class          => BatchAnonymizeService::class,
		BatchExtractionServiceInterface::class         => BatchExtractionService::class,
		BatchLifecycleServiceInterface::class          => BatchLifecycleService::class,
		BatchReportServiceInterface::class             => BatchReportService::class,
		BatchRequestServiceInterface::class            => BatchRequestService::class,
		BatchRoutingInterface::class                   => BatchRouting::class,
		BatchStateServiceInterface::class              => BatchStateService::class,
		BatchUploadServiceInterface::class             => BatchUploadService::class,
		BatchWorkUnitInterface::class                  => BatchWorkUnit::class,
		BridgeApiInterface::class                      => BridgeApi::class,
		BulkSigningRunnerInterface::class              => BulkSigningRunner::class,
		BulkSigningServiceInterface::class             => BulkSigningService::class,
		CaseArchiveServiceInterface::class             => CaseArchiveService::class,
		CaseSystemDeliveredFilesInterface::class       => CaseSystemDeliveredFiles::class,
		CaseSystemDeliveryServiceInterface::class      => CaseSystemDeliveryService::class,
		ClassificationDecisionServiceInterface::class  => ClassificationDecisionService::class,
		ConformanceServiceInterface::class             => ConformanceService::class,
		ConsentCrudServiceInterface::class             => ConsentCrudService::class,
		ConsentServiceInterface::class                 => ConsentService::class,
		ContractDatesInterface::class                  => ContractDates::class,
		ContractPartiesInterface::class                => ContractParties::class,
		ContractRepositoryInterface::class             => ContractRepository::class,
		ContractServiceInterface::class                => ContractService::class,
		ContractSigningLinkInterface::class            => ContractSigningLink::class,
		ContractTermSuggestionServiceInterface::class  => ContractTermSuggestionService::class,
		CorrespondenceSendServiceInterface::class      => CorrespondenceSendService::class,
		CorrespondenceServiceInterface::class          => CorrespondenceService::class,
		CurrentCallerInterface::class                  => CurrentCaller::class,
		CustomDictionaryAccessGateInterface::class     => CustomDictionaryAccessGate::class,
		CustomDictionaryServiceInterface::class        => CustomDictionaryService::class,
		DataResolverServiceInterface::class            => DataResolverService::class,
		DemoDataServiceInterface::class                => DemoDataService::class,
		DetectionProviderConfigInterface::class        => DetectionProviderConfig::class,
		DigitisationWorklistInterface::class           => DigitisationWorklist::class,
		DocumentActionAuditInterface::class            => DocumentActionAudit::class,
		DocumentCheckServiceInterface::class           => DocumentCheckService::class,
		DocumentComparisonServiceInterface::class      => DocumentComparisonService::class,
		DocumentCopyServiceInterface::class            => DocumentCopyService::class,
		DocumentDomainServiceInterface::class          => DocumentDomainService::class,
		DocumentDraftServiceInterface::class           => DocumentDraftService::class,
		DocumentFinalityRuleServiceInterface::class    => DocumentFinalityRuleService::class,
		DocumentMergeServiceInterface::class           => DocumentMergeService::class,
		DocumentObjectServiceResolverInterface::class  => DocumentObjectServiceResolver::class,
		DocumentReleaseServiceInterface::class         => DocumentReleaseService::class,
		DocumentReviewServiceInterface::class          => DocumentReviewService::class,
		DocumentSanitizationServiceInterface::class    => DocumentSanitizationService::class,
		DocumentServiceInterface::class                => DocumentService::class,
		DocumentShareServiceInterface::class           => DocumentShareService::class,
		DocumentValidationServiceInterface::class      => DocumentValidationService::class,
		DocumentVersionServiceInterface::class         => DocumentVersionService::class,
		DomainFolderReconcilerInterface::class         => DomainFolderReconciler::class,
		DomainFolderServiceInterface::class            => DomainFolderService::class,
		DossierManagementServiceInterface::class       => DossierManagementService::class,
		DossierObjectReaderInterface::class            => DossierObjectReader::class,
		DownloadAgreementGateInterface::class          => DownloadAgreementGate::class,
		EditorPageSupportInterface::class              => EditorPageSupport::class,
		EmailDocumentRepositoryInterface::class        => EmailDocumentRepository::class,
		EmailIngestionServiceInterface::class          => EmailIngestionService::class,
		EmailIngestionSettingsInterface::class         => EmailIngestionSettings::class,
		EmlPreviewServiceInterface::class              => EmlPreviewService::class,
		EnginePolicyMoveInterface::class               => EnginePolicyMove::class,
		EntityConsolidationServiceInterface::class     => EntityConsolidationService::class,
		EntitySearchServiceInterface::class            => EntitySearchService::class,
		ExternalMountValidatorInterface::class         => ExternalMountValidator::class,
		FieldFillProfileServiceInterface::class        => FieldFillProfileService::class,
		FileListingServiceInterface::class             => FileListingService::class,
		FileUploadServiceInterface::class              => FileUploadService::class,
		FinalDocumentCorrectionServiceInterface::class => FinalDocumentCorrectionService::class,
		FinalDocumentFailureMapperInterface::class     => FinalDocumentFailureMapper::class,
		FinalDocumentRepositoryInterface::class        => FinalDocumentRepository::class,
		FinalDocumentServiceInterface::class           => FinalDocumentService::class,
		FinalDocumentUnfreezeServiceInterface::class   => FinalDocumentUnfreezeService::class,
		FinancialExtractionServiceInterface::class     => FinancialExtractionService::class,
		FlatFileListServiceInterface::class            => FlatFileListService::class,
		FolderBatchServiceInterface::class             => FolderBatchService::class,
		FormatMatrixServiceInterface::class            => FormatMatrixService::class,
		GenerationRequestServiceInterface::class       => DocumentGenerationRequestService::class,
		GenerationSourceObjectInterface::class         => GenerationSourceObject::class,
		GlAccountSuggestionServiceInterface::class     => GlAccountSuggestionService::class,
		HuisstijlWriteGateInterface::class             => HuisstijlWriteGate::class,
		InboundClassificationServiceInterface::class   => InboundClassificationService::class,
		IntakeAcknowledgementServiceInterface::class   => IntakeAcknowledgementService::class,
		IntakeDefaultRuleServiceInterface::class       => IntakeDefaultRuleService::class,
		IntakeDetachmentServiceInterface::class        => IntakeDetachmentService::class,
		IntakeNotificationReachInterface::class        => IntakeNotificationReach::class,
		IntakeOverdueListInterface::class              => IntakeOverdueList::class,
		IntakePasswordRemovalInterface::class          => IntakePasswordRemoval::class,
		IntakeReadingProgressInterface::class          => IntakeReadingProgress::class,
		IntakeRepositoryInterface::class               => IntakeRepository::class,
		IntakeRoutingServiceInterface::class           => IntakeRoutingService::class,
		IntakeServiceInterface::class                  => IntakeService::class,
		IntegrityScanServiceInterface::class           => IntegrityScanService::class,
		LegalBasesSummaryServiceInterface::class       => LegalBasesSummaryService::class,
		LegalBasisProposalServiceInterface::class      => LegalBasisProposalService::class,
		LegalHoldCaseServiceInterface::class           => LegalHoldCaseService::class,
		LegalHoldNotificationsInterface::class         => LegalHoldNotifications::class,
		LibreSignCompletionInterface::class            => LibreSignCompletion::class,
		LlmDetectionProviderInterface::class           => LlmDetectionProvider::class,
		MailArchiveImportServiceInterface::class       => MailArchiveImportService::class,
		ManagedHuisstijlInterface::class               => HuisstijlProfileMapper::class,
		MdtoTransferServiceInterface::class            => MdtoTransferService::class,
		MergeJobRepositoryInterface::class             => MergeJobRepository::class,
		MetadataServiceInterface::class                => MetadataService::class,
		MultiFormatOutputProducerInterface::class      => MultiFormatOutputProducer::class,
		OcrResultRepositoryInterface::class            => OcrResultRepository::class,
		OcrRunServiceInterface::class                  => OcrRunService::class,
		OcrServiceInterface::class                     => OcrService::class,
		OfficeSuiteAvailabilityServiceInterface::class => OfficeSuiteAvailabilityService::class,
		OfficeSuiteCapabilityServiceInterface::class   => OfficeSuiteCapabilityService::class,
		OfficeTemplateServiceInterface::class          => OfficeTemplateService::class,
		OpenCatalogiPlatformInterface::class           => OpenCatalogiPlatform::class,
		OpenRegisterResolverInterface::class           => OpenRegisterResolver::class,
		OrganisationSettingsServiceInterface::class    => OrganisationSettingsService::class,
		OutputLayoutMoverInterface::class              => OutputLayoutMover::class,
		OutputLayoutResolverInterface::class           => OutputLayoutResolver::class,
		OwnFileResolverInterface::class                => OwnFileResolver::class,
		PageLayoutServiceInterface::class              => PageLayoutService::class,
		PaperOriginalImportInterface::class            => PaperOriginalImport::class,
		PartySuggestionServiceInterface::class         => PartySuggestionService::class,
		Pdfa3ConversionServiceInterface::class         => Pdfa3ConversionService::class,
		PdfConversionServiceInterface::class           => PdfConversionService::class,
		PdfPasswordRemovalServiceInterface::class      => PdfPasswordRemovalService::class,
		PdfServiceInterface::class                     => PdfService::class,
		PdfStampServiceInterface::class                => PdfStampService::class,
		PdfUaVerdictTaggerInterface::class             => PdfUaVerdictTagger::class,
		PeriodicDocumentServiceInterface::class        => PeriodicDocumentService::class,
		PersonalDataReportInterface::class             => PersonalDataReport::class,
		PolicyCrudServiceInterface::class              => PolicyCrudService::class,
		PolicyRetroactiveServiceInterface::class       => PolicyRetroactiveService::class,
		PortalConsentActsInterface::class              => PortalConsentActs::class,
		PortalSignerActsInterface::class               => PortalSignerActs::class,
		PortalSigningDocumentResolverInterface::class  => PortalSigningDocumentResolver::class,
		PostRegisterReaderInterface::class             => PostRegisterReader::class,
		PrintJobFileStoreInterface::class              => PrintJobFileStore::class,
		PrintJobRepositoryInterface::class             => PrintJobRepository::class,
		PrintJobServiceInterface::class                => PrintJobService::class,
		ProcessingCertificateServiceInterface::class   => ProcessingCertificateService::class,
		PseudonymMapServiceInterface::class            => PseudonymMapService::class,
		PseudonymRestoreServiceInterface::class        => PseudonymRestoreService::class,
		PublicationAccessInterface::class              => PublicationAccess::class,
		PublicationListComposerInterface::class        => PublicationListComposer::class,
		PublicationPipelineServiceInterface::class     => PublicationPipelineService::class,
		PublicationStoreInterface::class               => PublicationStore::class,
		ReadableFileResolverInterface::class           => ReadableFileResolver::class,
		ReceiptCaptureServiceInterface::class          => ReceiptCaptureService::class,
		ReceivedStampServiceInterface::class           => ReceivedStampService::class,
		RefusalGroundsLegacyMapInterface::class        => RefusalGroundsLegacyMap::class,
		RefusalGroundsResolverInterface::class         => RefusalGroundsResolver::class,
		RegistryEnrichmentServiceInterface::class      => RegistryEnrichmentService::class,
		RegistrySuggestionDecisionInterface::class     => RegistrySuggestionDecision::class,
		ReportRenderServiceInterface::class            => ReportRenderService::class,
		SanitizationStatusInterface::class             => SanitizationStatus::class,
		ScanBatchRepositoryInterface::class            => ScanBatchRepository::class,
		ScanBatchServiceInterface::class               => ScanBatchService::class,
		ScanProfileServiceInterface::class             => ScanProfileService::class,
		SchemaFieldFillServiceInterface::class         => SchemaFieldFillService::class,
		ScopeRedactionServiceInterface::class          => ScopeRedactionService::class,
		SealedFileWriterInterface::class               => SealedFileWriter::class,
		SeparatorSheetServiceInterface::class          => SeparatorSheetService::class,
		SessionUserFileInterface::class                => SessionUserFile::class,
		SettingsServiceInterface::class                => SettingsService::class,
		SignatureVerificationLinksInterface::class     => SignatureVerificationLinkService::class,
		SignerAuthSettingsInterface::class             => SignerAuthSettings::class,
		SignerStepUpServiceInterface::class            => SignerStepUpService::class,
		SigningAuditServiceInterface::class            => SigningAuditService::class,
		SigningCancellationServiceInterface::class     => SigningCancellationService::class,
		SigningDelegationServiceInterface::class       => SigningDelegationService::class,
		SigningEnvelopeServiceInterface::class         => SigningEnvelopeService::class,
		SigningEvidenceServiceInterface::class         => SigningEvidenceService::class,
		SigningFolderServiceInterface::class           => SigningFolderService::class,
		SigningMandateServiceInterface::class          => SigningMandateService::class,
		SigningRetentionCheckInterface::class          => SigningRetentionCheck::class,
		SigningServiceInterface::class                 => SigningService::class,
		SigningSourceTallyInterface::class             => SigningSourceTally::class,
		SigningVerificationServiceInterface::class     => SigningVerificationService::class,
		SubjectErasureRunInterface::class              => SubjectErasureRun::class,
		SubjectErasureServiceInterface::class          => SubjectErasureService::class,
		TemplateImportServiceInterface::class          => TemplateImportService::class,
		TemplatePreviewServiceInterface::class         => TemplatePreviewService::class,
		TemplateServiceInterface::class                => TemplateService::class,
		TemplateVersionServiceInterface::class         => TemplateVersionService::class,
		TextFragmentServiceInterface::class            => TextFragmentService::class,
		UploadFragmentReaperInterface::class           => UploadFragmentReaper::class,
		UploadPolicyServiceInterface::class            => UploadPolicyService::class,
		ValidationProfileResolverInterface::class      => ValidationProfileResolver::class,
		WaarmerkCmsInterface::class                    => WaarmerkCms::class,
		WaarmerkServiceInterface::class                => WaarmerkService::class,
		WaarmerkSettingsInterface::class               => WaarmerkSettings::class,
		WaarmerkVerifierInterface::class               => WaarmerkVerifier::class,
		WaitingWorkServiceInterface::class             => WaitingWorkService::class,
		WizardServiceInterface::class                  => WizardService::class,
		WorkbenchEngineBridgeInterface::class          => WorkbenchEngineBridge::class,
	];

	/**
	 * Alias every contract to its implementation.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	public function register(IRegistrationContext $context): void {
		foreach (self::BINDINGS as $contract => $implementation) {
			$context->registerServiceAlias($contract, $implementation);
		}

	}//end register()
}//end class
