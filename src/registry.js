/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * V2 component registry for filinq (hydra ADR-036).
 *
 * Keys must match the `component` strings used in the manifest's
 * `type: "custom"` pages and the `widgetKey` strings used in the
 * manifest's top-level `widgets[]` arrays. Each entry is
 * `{ kind, component }`.
 *
 * Recognised kinds: page, modal, widget, section, form-field, cell-renderer.
 *
 * Resolution paths at runtime:
 *   - `pages[].type === 'custom'` → CnPageRenderer resolves
 *     `page.component` against `customComponents` (derived from the
 *     `kind:"page"` entries of this registry in src/main.js).
 *   - `pages[].widgets[].widgetKey` (v2 uniform widget array) →
 *     CnWidgetGrid resolves against the `registry` prop and mounts the
 *     matching `kind:"widget"` entry's component.
 *   - `pages[].config.bodyWidgets[].component` (a detail page's body
 *     section) → CnDetailPage resolves it against the `registry` prop and
 *     mounts the `kind:"section"` entry's component.
 *   - Future `kind:"modal"` entries are looked up directly from the
 *     `registry` prop by CnAppRoot.
 *
 * Dashboard note: the Dashboard page is a manifest `type:"dashboard"` page.
 * Its consent KPIs and pending list are shared stat and object-table
 * widgets; its one custom cell, `DashboardAnonymizationWidget`, mounts
 * through the page's `slots` map, so it is registered as `kind:"page"`.
 *
 * Every other page entry stays `kind:"page"` because filinq's domain
 * pages fall back to bespoke views — consent, anonymization, templates
 * and signing have hybrid data paths (filinq PHP controllers + custom
 * sidebars) that the library's built-in index/detail page-types do not
 * cover yet. See each page's `_note` in src/manifest.json for the
 * specific reason a `type:"custom"` entry stayed in place.
 *
 * Pre-existing fix (openspec/changes/orphaned-surface-restoration): the
 * `TemplateIndex` and `SigningRequestList` registry entries used to point
 * at components superseded by the Phase-8 `type:"index"` decomposition
 * (see the `Templates` / `SigningRequests` `_note` fields in
 * src/manifest.json) — registered here but referenced by NO manifest
 * page, contradicting this file's own "keys must match a manifest
 * `component` string" contract. Removed. `TemplateIndex.vue` and
 * `SigningRequestList.vue` stay on disk (not deleted — see the
 * reachability guard's `KNOWN_HEADLESS` allow-list in
 * tests/unit/reachability.spec.js for why) but are no longer registered.
 *
 * Restoration additions (openspec/changes/orphaned-surface-restoration):
 * `CorrespondenceIndex`, `SignatureVerification`,
 * `ProhibitionIndex`, `StandingConsentIndex` (kind:"page") were built
 * (backends live at HEAD) but never registered, so they 404'd through the
 * manifest router while their only wiring was the dead `src/router/index.js`
 * (also removed by this change). See
 * openspec/changes/orphaned-surface-restoration/design.md D3–D5. Both are
 * manifest index pages over the policy endpoints since
 * openspec/changes/declarative-pages-g1-1; their create and edit dialog is
 * the `ProhibitionModal` / `StandingConsentModal` entry.
 *
 * @type {Record<string, { kind: string, component: object }>}
 */

import { defineAsyncComponent, h } from 'vue'

/**
 * One registry component, loaded on first render (PERF-HANDOFF fleet lazy
 * registry, pipelinq#4543): keeps every page out of filinq-main.js, so a
 * page downloads only its own code.
 *
 * @param {() => Promise<object>} loader Dynamic import of the component's SFC.
 * @return {object} An async component.
 */
const lazy = (loader) => defineAsyncComponent(loader)

const DossierFormModal = lazy(() => import('./dialogs/DossierFormModal.vue'))
const AnonymizationRecentWidget = lazy(
	() => import('./views/anonymization/AnonymizationRecentWidget.vue'),
)
const FolderAnonymizationView = lazy(
	() => import('./views/anonymization/FolderAnonymizationView.vue'),
)
const ReviewWorkbench = lazy(
	() => import('./views/anonymization/ReviewWorkbench.vue'),
)
const BatchOperationDetail = lazy(
	() => import('./views/batchOperations/BatchOperationDetail.vue'),
)
const ClassificationCorrectDialog = lazy(
	() => import('./dialogs/ClassificationCorrectDialog.vue'),
)
const ComparisonView = lazy(() => import('./views/comparison/ComparisonView.vue'))
const ConsentDetailBody = lazy(
	() => import('./views/consent/ConsentDetailBody.vue'),
)
const ConsentIndex = lazy(() => import('./views/consent/ConsentIndex.vue'))
const ContractWorkspace = lazy(() => import('./views/contracts/ContractWorkspace.vue'))
const ContractPipeline = lazy(() => import('./views/contracts/ContractPipeline.vue'))
const CorrespondenceIndex = lazy(
	() => import('./views/correspondence/CorrespondenceIndex.vue'),
)
const CustomDictionaryTerms = lazy(
	() => import('./views/customDictionary/CustomDictionaryTerms.vue'),
)
const DashboardAnonymizationWidget = lazy(
	() => import('./views/dashboard/DashboardAnonymizationWidget.vue'),
)
const DestructionListReview = lazy(
	() => import('./views/destructionLists/DestructionListReview.vue'),
)
const DossierWorkspace = lazy(() => import('./views/dossier/DossierWorkspace.vue'))
const DraftEditor = lazy(() => import('./views/drafts/DraftEditor.vue'))
const EntitySearch = lazy(() => import('./views/entitySearch/EntitySearch.vue'))
const FlowDetailSidebar = lazy(() => import('./views/flows/FlowDetailSidebar.vue'))
const IntakeAssignRowDialog = lazy(() => import('./dialogs/intake/IntakeAssignRowDialog.vue'))
const IntakeDeadlineRowDialog = lazy(() => import('./dialogs/intake/IntakeDeadlineRowDialog.vue'))
const IntakeFieldFillRowDialog = lazy(() => import('./dialogs/intake/IntakeFieldFillRowDialog.vue'))
const IntakeNotesRowDialog = lazy(() => import('./dialogs/intake/IntakeNotesRowDialog.vue'))
const IntakeRoutingDialog = lazy(() => import('./dialogs/intake/IntakeRoutingDialog.vue'))
const IntakeUnlockRowDialog = lazy(() => import('./dialogs/intake/IntakeUnlockRowDialog.vue'))
const SeparatorSheetsDialog = lazy(() => import('./dialogs/SeparatorSheetsDialog.vue'))
const ScanProfileModal = lazy(() => import('./dialogs/ScanProfileModal.vue'))
const MailArchiveImport = lazy(
	() => import('./views/mailArchiveImport/MailArchiveImport.vue'),
)
const MyDocumentsIndex = lazy(
	() => import('./views/myDocuments/MyDocumentsIndex.vue'),
)
const OrganisationSettingsSection = lazy(
	() => import('./views/organisation/OrganisationSettingsSection.vue'),
)
const PolicyRuleModal = lazy(() => import('./dialogs/PolicyRuleModal.vue'))

/**
 * The policy rule dialog fixed to one surface, so the manifest can open it by
 * key alone (an index page's `createModal` passes no props).
 *
 * @param {string} surface `prohibition` or `standingConsent`.
 * @return {object} The component.
 */
function policyRuleModal(surface) {
	return {
		name: 'PolicyRuleModal-' + surface,
		inheritAttrs: false,
		render() {
			return h(PolicyRuleModal, { ...this.$attrs, surface })
		},
	}
}
const PublicationsPage = lazy(
	() => import('./views/publications/PublicationsPage.vue'),
)
const SignatureVerification = lazy(
	() => import('./views/signing/SignatureVerification.vue'),
)
const SigningDelegationsDialog = lazy(() => import('./modals/SigningDelegationsDialog.vue'))
const SigningFolderPassDialog = lazy(() => import('./modals/SigningFolderPassDialog.vue'))
const SigningFolderReadModal = lazy(() => import('./modals/SigningFolderReadModal.vue'))
const SigningFolderFillInDialog = lazy(() => import('./modals/SigningFolderFillInDialog.vue'))
const SigningRequestActions = lazy(
	() => import('./views/signing/SigningRequestActions.vue'),
)
const SigningAssuranceField = lazy(
	() => import('./views/signing/widgets/SigningAssuranceField.vue'),
)
const SigningFieldPlacementField = lazy(
	() => import('./views/signing/widgets/SigningFieldPlacementField.vue'),
)
const SigningSendActions = lazy(
	() => import('./views/signing/widgets/SigningSendActions.vue'),
)
const SubjectErasures = lazy(
	() => import('./views/subjectErasures/SubjectErasures.vue'),
)
const TemplateDetail = lazy(() => import('./views/templates/TemplateDetail.vue'))
const TemplateImport = lazy(() => import('./views/templates/TemplateImport.vue'))
const VersionsView = lazy(() => import('./views/versions/VersionsView.vue'))
const WizardRunner = lazy(() => import('./views/wizard/WizardRunner.vue'))

export default {
	// --- Flows (ADR-110 Decision 4). Only the SIDEBAR is an app component;
	//     the list and the canvas are the shared `flows` / `flow-detail`
	//     manifest page types. CnFlowSidebar has to mount in the NC app
	//     sidebar for the canvas to keep full width. ---
	FlowDetailSidebar: { kind: 'page', component: FlowDetailSidebar },

	// The Dashboard page's one custom cell (`slots` of the dashboard page).
	DashboardAnonymizationWidget: {
		kind: 'page',
		component: DashboardAnonymizationWidget,
	},
	ConsentIndex: { kind: 'page', component: ConsentIndex },
	AnonymizationRecentWidget: {
		kind: 'page',
		component: AnonymizationRecentWidget,
	},
	ReviewWorkbench: { kind: 'page', component: ReviewWorkbench },
	FolderAnonymizationView: { kind: 'page', component: FolderAnonymizationView },
	TemplateDetail: { kind: 'page', component: TemplateDetail },
	TemplateImport: { kind: 'page', component: TemplateImport },
	WizardRunner: { kind: 'page', component: WizardRunner },
	// The signing folder page's row, bulk and header-action pieces (declarative-pages-g1-3).
	SigningDelegationsDialog: { kind: 'modal', component: SigningDelegationsDialog },
	SigningFolderPassDialog: { kind: 'modal', component: SigningFolderPassDialog },
	SigningFolderReadModal: { kind: 'modal', component: SigningFolderReadModal },
	SigningFolderFillInDialog: { kind: 'modal', component: SigningFolderFillInDialog },
	SigningRequestActions: { kind: 'section', component: SigningRequestActions },
	// The New Signing Request form page (type:form): its submit handler and
	// the three widget fields that read the live answers.
	// Called by the form page as (payload, route, router), passed on as they come.
	createSigningRequest: async (...submission) => {
		const { createSigningRequest } = await import(
			'./views/signing/createSigningRequest.js'
		)
		return createSigningRequest(...submission)
	},
	SigningAssuranceField: { kind: 'section', component: SigningAssuranceField },
	SigningFieldPlacementField: {
		kind: 'section',
		component: SigningFieldPlacementField,
	},
	SigningSendActions: { kind: 'section', component: SigningSendActions },
	SignatureVerification: { kind: 'page', component: SignatureVerification },
	MyDocumentsIndex: { kind: 'page', component: MyDocumentsIndex },
	ContractWorkspace: { kind: 'section', component: ContractWorkspace },
	BatchOperationDetail: { kind: 'section', component: BatchOperationDetail },
	DestructionListReview: { kind: 'section', component: DestructionListReview },
	ContractPipeline: { kind: 'page', component: ContractPipeline },
	SubjectErasures: { kind: 'page', component: SubjectErasures },
	// The body of the OrganisationSettings `type: "settings"` page. It is
	// `kind: "page"` because CnSettingsPage resolves a section component
	// against `customComponents`, which src/main.js builds from those entries.
	OrganisationSettingsSection: {
		kind: 'page',
		component: OrganisationSettingsSection,
	},
	ScanProfileModal: { kind: 'modal', component: ScanProfileModal },
	MailArchiveImport: { kind: 'page', component: MailArchiveImport },
	ClassificationCorrectDialog: {
		kind: 'modal',
		component: ClassificationCorrectDialog,
	},
	EntitySearch: { kind: 'page', component: EntitySearch },
	PublicationsPage: { kind: 'page', component: PublicationsPage },
	ComparisonView: { kind: 'page', component: ComparisonView },
	VersionsView: { kind: 'page', component: VersionsView },
	CorrespondenceIndex: { kind: 'page', component: CorrespondenceIndex },
	DraftEditor: { kind: 'page', component: DraftEditor },
	ProhibitionModal: { kind: 'modal', component: policyRuleModal('prohibition') },
	StandingConsentModal: {
		kind: 'modal',
		component: policyRuleModal('standingConsent'),
	},
	DossierWorkspace: { kind: 'section', component: DossierWorkspace },
	DossierFormModal: { kind: 'modal', component: DossierFormModal },
	IntakeAssignRowDialog: { kind: 'modal', component: IntakeAssignRowDialog },
	IntakeDeadlineRowDialog: { kind: 'modal', component: IntakeDeadlineRowDialog },
	IntakeFieldFillRowDialog: { kind: 'modal', component: IntakeFieldFillRowDialog },
	IntakeNotesRowDialog: { kind: 'modal', component: IntakeNotesRowDialog },
	IntakeRoutingDialog: { kind: 'modal', component: IntakeRoutingDialog },
	IntakeUnlockRowDialog: { kind: 'modal', component: IntakeUnlockRowDialog },
	SeparatorSheetsDialog: { kind: 'modal', component: SeparatorSheetsDialog },
	ConsentDetailBody: { kind: 'section', component: ConsentDetailBody },
	CustomDictionaryTerms: { kind: 'section', component: CustomDictionaryTerms },
}
