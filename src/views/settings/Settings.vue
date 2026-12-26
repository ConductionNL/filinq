<!--
  - SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- Fleet admin page (hydra admin-settings-tabs, ADR-004 Settings; board FqSettings):
	     one shell, seven tabs, the open tab in the fragment (#detection), one tab mounted at a time.
	     The first tab is the default slot under the version card. -->
	<CnAdminSettingsShell
		appId="filinq"
		appName="Filinq"
		look="board"
		title="Filinq"
		:tabs="tabs"
		tabsVariant="underline"
		tabInFragment
		lazyTabs
		:breadcrumbs="breadcrumbs"
		:breadcrumbNote="t('filinq', 'applies to the whole organisation')"
		docUrl="https://filinq.app"
		:showReimport="false"
		@tabChange="activeTab = $event">
		<NcSettingsSection
			:name="t('filinq', 'Data Storage')"
			:description="
				t(
					'filinq',
					'Configure Open Register integration for consent data storage',
				)
			">
			<div v-if="!loading">
				<div v-if="!openRegisterInstalled">
					<NcNoteCard type="info">
						{{
							t(
								'filinq',
								'Open Registers is not installed. It is required for Filinq to function properly.',
							)
						}}
					</NcNoteCard>
					<NcButton
						variant="primary"
						@click="
							openLink(
								'/index.php/settings/apps/organization/openregister',
								'_blank',
							)
						">
						<template #icon>
							<Restart :size="20" />
						</template>
						{{ t('filinq', 'Install Open Registers') }}
					</NcButton>
				</div>

				<div v-for="type in objectTypes" :key="type">
					<h3>
						{{
							type === 'publicationConsent'
								? t('filinq', 'Publication Consent')
								: type
						}}
					</h3>
					<div class="selectionContainer">
						<NcSelect
							v-bind="availableRegistersOptions"
							v-model="sections[type].selectedRegister"
							:inputLabel="t('filinq', 'Register')"
							:loading="sections[type].loading"
							:disabled="loading || sections[type].loading"
							@update:modelValue="onRegisterChange(type)" />

						<NcSelect
							v-if="sections[type].selectedRegister?.value"
							v-bind="
								globalSchemasOptions[
									sections[type].selectedRegister.value
								]
							"
							v-model="sections[type].selectedSchema"
							:inputLabel="t('filinq', 'Schema')"
							:loading="sections[type].loading"
							:disabled="loading || sections[type].loading" />

						<NcButton
							variant="primary"
							:disabled="
								loading
								|| saving
								|| sections[type].loading
								|| !sections[type].selectedRegister?.value
								|| !sections[type].selectedSchema?.value
							"
							@click="saveConfig(type)">
							<template #icon>
								<NcLoadingIcon
									v-if="loading || sections[type].loading"
									:size="20" />
								<Plus v-else :size="20" />
							</template>
							{{ t('filinq', 'Save') }}
						</NcButton>
					</div>
				</div>
			</div>
			<NcLoadingIcon
				v-if="loading"
				class="loadingIcon"
				:size="64"
				appearance="dark"
				:name="t('filinq', 'Loading settings')" />
		</NcSettingsSection>

		<!-- files-confidential-labels — read-only signal ingested from
		     files_confidential (TSCP/BAILS system tags). No policy/enforcement
		     of its own: the vocabulary controls which tag names are recognised,
		     and the priority hint (off by default) only reorders batch/folder
		     analysis. -->
		<NcSettingsSection
			:name="t('filinq', 'Confidentiality Labels')"
			:description="
				t(
					'filinq',
					'Consume confidentiality labels already assigned by files_confidential (TSCP/BAILS) as a read-only sensitivity signal. This never blocks, redacts or gates anything.',
				)
			">
			<SettingSwitchRow
				v-model="settings['filinq.confidentiality.prioritise_analysis']"
				:label="
					t(
						'filinq',
						'Prioritise higher-confidentiality files in batch/folder analysis',
					)
				"
				:description="
					t(
						'filinq',
						'Off by default. When enabled, files with a higher confidentiality label are analysed sooner. This is a suggestion only: it never skips, blocks or redacts files.',
					)
				" />

			<div class="setting-item">
				<div class="input-field">
					<label for="confidentiality-vocabulary">{{
						t('filinq', 'Label vocabulary (JSON)')
					}}</label>
					<textarea
						id="confidentiality-vocabulary"
						v-model="confidentialityVocabularyText"
						rows="4"
						class="confidentiality-vocabulary-input"
						@blur="onConfidentialityVocabularyBlur" />
				</div>
				<NcNoteCard v-if="confidentialityVocabularyError" type="error">
					{{ confidentialityVocabularyError }}
				</NcNoteCard>
				<div class="setting-description">
					{{
						t(
							'filinq',
							'Maps files_confidential tag names to a normalised level (higher = more confidential). Unmatched tags are ignored. Default: Public=0, Internal=1, Confidential=2, Secret=3.',
						)
					}}
				</div>
			</div>
		</NcSettingsSection>

		<!-- Page layouts (documents-from-a-template REQ-DFT-01): their own endpoints -->
		<PageLayoutSettings v-if="isAdmin" />

		<SaveAllBar :saving="saving" :loading="loading" @save="saveAll" />

		<template #tab-detection>
			<!-- Anonymiser backend warning (shown when regex-only and admin has not dismissed) -->
			<AnonymiserBackendWarning
				v-if="isAdmin"
				:showWarning="anonymiserBackend.showWarning"
				:appApiInstalled="anonymiserBackend.appApiInstalled"
				:warning="anonymiserBackend.warning"
				:activeMethod="anonymiserBackend.activeMethod"
				:effectiveMethod="anonymiserBackend.effectiveMethod"
				:showActiveBackend="true"
				@dismissed="onAnonymiserWarningDismissed" />

			<NcSettingsSection
				:name="t('filinq', 'Anonymisation')"
				:description="
					t(
						'filinq',
						'Configure how anonymised documents are written back to Nextcloud',
					)
				">
				<!-- redaction-guarantees-from-the-engine 5: the guarantees live in OpenRegister -->
				<div class="setting-item" data-testid="engine-guarantees">
					<NcNoteCard type="info">
						{{
							t(
								'filinq',
								'What leaves the building is guaranteed by OpenRegister, the engine every app redacts through: it verifies every anonymised copy, holds it until it is reviewed when review is required, and applies the always-redact and never-redact lists and the Woo profile. Filinq is the workbench where you review and decide. Change the guarantees in OpenRegister.',
							)
						}}
					</NcNoteCard>
					<NcButton
						variant="secondary"
						@click="
							openLink(
								'/index.php/settings/admin/openregister',
								'_blank',
							)
						">
						<template #icon>
							<OpenInNew :size="20" />
						</template>
						{{
							t(
								'filinq',
								'Open the redaction settings in OpenRegister',
							)
						}}
					</NcButton>
				</div>

				<div
					v-if="isAdmin && anonymiserBackend.warningDismissed"
					class="setting-item">
					<div class="setting-label">
						{{ t('filinq', 'Show anonymiser backend warning') }}
					</div>
					<NcCheckboxRadioSwitch
						:aria-label="t('filinq', 'Show anonymiser backend warning')"
						:modelValue="false"
						type="switch"
						@update:modelValue="resetAnonymiserWarning" />
					<div class="setting-description">
						{{
							t(
								'filinq',
								'Re-enable the anonymiser backend warning banner. It was previously dismissed and will appear again on the next page load.',
							)
						}}
					</div>
				</div>

				<div class="setting-item">
					<div class="setting-label">
						{{
							t(
								'filinq',
								'Default output format for anonymised documents',
							)
						}}
					</div>
					<NcCheckboxRadioSwitch
						v-for="option in outputFormatOptions"
						:key="option.value"
						:modelValue="
							settings['filinq.anonymisation.default_output_format']
						"
						:value="option.value"
						name="anonymisation_output_format"
						type="radio"
						@update:modelValue="
							settings['filinq.anonymisation.default_output_format'] =
								$event
						">
						{{ option.label }}
					</NcCheckboxRadioSwitch>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'Controls what the anonymise endpoints write back to Nextcloud Files by default. "PDF only" converts the result to PDF/A-3b and then deletes the native-format intermediate, so no re-editable copy of the redacted document is left behind. PDF flattens the text into a glyph stream and strips most metadata channels that would otherwise still name the original entities. "PDF and native file" also keeps the native version (DOCX, ODT, …) alongside the PDF. "Native format only" skips conversion entirely. Callers can always override per-request by sending outputFormat: "pdf-only", "pdf", or "preserve".',
							)
						}}
					</div>
					<div
						v-if="
							settings['filinq.anonymisation.default_output_format']
							!== 'preserve'
						"
						class="setting-description">
						<em>{{
							t(
								'filinq',
								'Conversion requires either a supported Office app integration (Collabora, OnlyOffice, or Euro Office) for the best fidelity, or the bundled PhpWord + mPDF fallback for DOC/DOCX/ODT/RTF/HTML/TXT. Spreadsheet and presentation formats are not supported in the fallback tier and will return an error unless an Office app is configured.',
							)
						}}</em>
					</div>
				</div>

				<div class="setting-item">
					<div class="setting-label">
						{{ t('filinq', 'Four eyes when anonymising') }}
					</div>
					<NcCheckboxRadioSwitch
						v-for="option in fourEyesOptions"
						:key="option.value"
						:modelValue="settings.redaction_four_eyes"
						:value="option.value"
						name="redaction_four_eyes"
						type="radio"
						@update:modelValue="settings.redaction_four_eyes = $event">
						{{ option.label }}
					</NcCheckboxRadioSwitch>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'Whether the person who checked the findings of a document may also anonymise it. With four eyes a colleague must anonymise it. A Woo case is a dossier run, or a document a case system flags as one.',
							)
						}}
					</div>
				</div>

				<div class="setting-item">
					<NcTextField
						:modelValue="settings['anonymisation.output_subfolder_name']"
						:label="t('filinq', 'Subfolder for anonymised copies')"
						:error="!!outputSubfolderError"
						:helperText="
							outputSubfolderError
							|| t(
								'filinq',
								'Use lowercase letters, digits, hyphens and underscores only.',
							)
						"
						@update:modelValue="
							settings['anonymisation.output_subfolder_name'] = $event
						" />
					<div class="setting-description">
						{{
							t(
								'filinq',
								'Batch and folder anonymisation put the redacted copies in this subfolder, next to the originals.',
							)
						}}
					</div>
				</div>

				<div class="setting-item">
					<NcTextField
						:modelValue="String(settings['filinq.review.certain_from'])"
						type="number"
						min="0"
						max="1"
						step="0.05"
						:label="t('filinq', 'Certain from (review workbench)')"
						:helperText="
							t(
								'filinq',
								'A detected finding below this confidence is shown as uncertain and needs an explicit decision before the document can be marked as reviewed. It cannot be lower than the detection floor set in OpenRegister.',
							)
						"
						data-testid="certain-from"
						@update:modelValue="
							settings['filinq.review.certain_from'] = $event
						" />
				</div>

				<div class="setting-item">
					<NcTextField
						:modelValue="settings['woo.default_publisher']"
						:label="t('filinq', 'Publisher (TOOI identifier)')"
						:helperText="
							t(
								'filinq',
								'A new publication starts with this publisher.',
							)
						"
						data-testid="settings-woo-default-publisher"
						@update:modelValue="
							settings['woo.default_publisher'] = $event
						" />
				</div>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('filinq', 'Entity types to detect')"
				:description="
					t(
						'filinq',
						'Choose which entity types are detected automatically during analysis. Types left off are not detected or stored, but can still be added manually per document and will be anonymised. Leaving every type on detects all types.',
					)
				">
				<EntityTypeSelector
					v-model="enabledEntityTypes"
					:options="grondslagEntityTypes" />
			</NcSettingsSection>

			<!-- Entity detection provider (llm-entity-detection-provider): its own admin endpoint -->
			<DetectionProviderSettings v-if="isAdmin" />

			<NcSettingsSection
				:name="t('filinq', 'Legal basis per entity type')"
				:description="
					t(
						'filinq',
						'Propose a default legal basis (grondslag) per detected entity type. After analysis, each detected entity is pre-filled with the selected basis (or bases) for its type when none has been assigned yet. Operators can always override, and entity types left unmapped get no proposal.',
					)
				">
				<div v-if="grondslagBaseOptions.length === 0" class="setting-item">
					<NcNoteCard type="info">
						{{
							t(
								'filinq',
								'No legal bases (grondslagen) are available yet. Add base records to the dossier register to map them here.',
							)
						}}
					</NcNoteCard>
				</div>
				<div v-else>
					<div
						v-for="entityType in grondslagEntityTypes"
						:key="entityType"
						class="setting-item">
						<div class="setting-label">
							{{ entityType }}
						</div>
						<NcSelect
							:options="grondslagBaseOptions"
							:multiple="true"
							:closeOnSelect="false"
							:modelValue="selectedBasesFor(entityType)"
							:inputLabel="t('filinq', 'Proposed legal basis')"
							:placeholder="t('filinq', 'No proposal')"
							@update:modelValue="onBasesChange(entityType, $event)" />
					</div>
				</div>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('filinq', 'Consent Settings')"
				:description="
					t(
						'filinq',
						'Configure GDPR publication consent tracking settings',
					)
				">
				<div class="setting-item">
					<div class="input-field">
						<label for="objection-period">{{
							t('filinq', 'Objection Period (days)')
						}}</label>
						<input
							id="objection-period"
							v-model.number="
								settings.publication_objection_period_days
							"
							type="number"
							min="1"
							max="365"
							placeholder="28" />
					</div>
					<span class="setting-description">
						{{
							t(
								'filinq',
								'Minimum number of days entities have to submit an objection before publication (Wet Open Overheid: minimum 4 weeks)',
							)
						}}
					</span>
				</div>
			</NcSettingsSection>

			<ModelFillingSettings v-if="isAdmin" />

			<SaveAllBar :saving="saving" :loading="loading" @save="saveAll" />
		</template>

		<template #tab-documents>
			<NcSettingsSection
				:name="t('filinq', 'OCR Document Scanning')"
				:description="
					t(
						'filinq',
						'Configure Tesseract OCR for extracting text from scanned documents and images',
					)
				">
				<!-- Tesseract availability status -->
				<div v-if="ocrStatus.tesseractAvailable" class="setting-item">
					<NcNoteCard type="success">
						{{
							t('filinq', 'Tesseract OCR is installed: {version}', {
								version: ocrStatus.tesseractVersion || 'unknown',
							})
						}}
					</NcNoteCard>
				</div>
				<div v-else class="setting-item">
					<NcNoteCard type="warning">
						{{
							t(
								'filinq',
								'Tesseract OCR is not installed. Install tesseract-ocr on the server to enable OCR for scanned documents.',
							)
						}}
					</NcNoteCard>
				</div>

				<!-- qpdf availability: unlocking a password-protected PDF needs it (REQ-PPR-003) -->
				<div class="setting-item" data-testid="qpdf-status">
					<NcNoteCard :type="qpdfStatus.available ? 'success' : 'warning'">
						{{
							qpdfStatus.available
								? t('filinq', 'qpdf is installed: {version}', {
										version: qpdfStatus.version || 'unknown',
									})
								: t(
										'filinq',
										'qpdf is not installed. Install qpdf on the server to remove the password of a locked PDF.',
									)
						}}
					</NcNoteCard>
				</div>

				<!-- OCR enable/disable toggle -->
				<SettingSwitchRow
					v-model="settings.ocr_enabled"
					:label="t('filinq', 'Enable OCR')"
					:description="
						t(
							'filinq',
							'Automatically extract text from scanned documents and images using Tesseract OCR',
						)
					" />

				<!-- Read arriving intake scans in the background (intake-ocr-on-arrival) -->
				<SettingSwitchRow
					v-model="settings.ocr_on_arrival"
					:label="t('filinq', 'Read scans on arrival')"
					:description="
						t(
							'filinq',
							'Read the text of a scan or photo in the inbox as soon as it arrives, so it can be searched. Needs OCR on and Tesseract installed.',
						)
					" />

				<!-- Language selection -->
				<div class="setting-item">
					<div class="setting-label">
						{{ t('filinq', 'OCR Languages') }}
					</div>
					<div class="ocr-languages">
						<NcCheckboxRadioSwitch
							:modelValue="ocrLanguages.nld"
							@update:modelValue="ocrLanguages.nld = $event">
							{{ t('filinq', 'Dutch (nld)') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							:modelValue="ocrLanguages.eng"
							@update:modelValue="ocrLanguages.eng = $event">
							{{ t('filinq', 'English (eng)') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							:modelValue="ocrLanguages.deu"
							@update:modelValue="ocrLanguages.deu = $event">
							{{ t('filinq', 'German (deu)') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							:modelValue="ocrLanguages.fra"
							@update:modelValue="ocrLanguages.fra = $event">
							{{ t('filinq', 'French (fra)') }}
						</NcCheckboxRadioSwitch>
					</div>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'Select languages for OCR text recognition. At least one language must be selected.',
							)
						}}
					</div>
				</div>

				<!-- DPI configuration -->
				<div class="setting-item">
					<div class="input-field">
						<label for="ocr-dpi">{{ t('filinq', 'OCR DPI') }}</label>
						<input
							id="ocr-dpi"
							v-model.number="settings.ocr_dpi"
							type="number"
							min="72"
							max="600"
							placeholder="300" />
					</div>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'DPI for PDF-to-image conversion during OCR. Higher values improve accuracy but increase processing time. Default: 300.',
							)
						}}
					</div>
				</div>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('filinq', 'PDF/A validation')"
				:description="
					t(
						'filinq',
						'Check documents against the PDF/A standard with veraPDF, installed on this server. Documents are never sent elsewhere.',
					)
				">
				<div class="setting-item" data-testid="verapdf-status">
					<NcNoteCard v-if="veraPdfStatus.available" type="success">
						{{
							t(
								'filinq',
								'The PDF/A validator is installed: {version}',
								{
									version: veraPdfStatus.version,
								},
							)
						}}
					</NcNoteCard>
					<NcNoteCard v-else-if="!veraPdfStatus.enabled" type="info">
						{{
							t(
								'filinq',
								'The PDF/A validator is switched off in the app config (filinq.verapdf.enabled).',
							)
						}}
					</NcNoteCard>
					<NcNoteCard v-else type="warning">
						{{
							t(
								'filinq',
								'The PDF/A validator (veraPDF) is not installed. Without it, Filinq only checks that a PDF claims to be PDF/A, not that it is.',
							)
						}}
					</NcNoteCard>
				</div>
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('filinq', 'Metadata Enrichment')"
				:description="
					t(
						'filinq',
						'Configure automatic metadata enrichment for documents',
					)
				">
				<SettingSwitchRow
					v-model="settings.enable_language_detection"
					:label="t('filinq', 'Language Detection')"
					:description="
						t('filinq', 'Automatically detect the language of documents')
					" />

				<SettingSwitchRow
					v-model="settings.enable_keyword_extraction"
					:label="t('filinq', 'Keyword Extraction')"
					:description="
						t(
							'filinq',
							'Automatically extract keywords from document content',
						)
					" />

				<SettingSwitchRow
					v-model="settings.enable_topic_classification"
					:label="t('filinq', 'Topic Classification')"
					:description="
						t('filinq', 'Automatically classify documents by topic')
					" />

				<SettingSwitchRow
					v-model="settings.enable_contract_term_extraction"
					:label="t('filinq', 'Contract terms')"
					:description="
						t(
							'filinq',
							'Suggest dates, notice periods and values from contract documents. A suggestion changes nothing until somebody accepts it.',
						)
					" />

				<SettingSwitchRow
					v-model="settings.enable_inbound_classification"
					:label="t('filinq', 'Inbound classification')"
					:description="
						t(
							'filinq',
							'Suggest a document type, a sender and a dossier for documents that come in. A suggestion changes nothing until somebody confirms it.',
						)
					"
					data-testid="settings-inbound-classification" />

				<!-- BRP lookup of a BSN on an arriving document (intake-base-registry-enrichment D3): off by default. -->
				<SettingSwitchRow
					v-model="settings['intake.brp_lookup_enabled']"
					:label="t('filinq', 'Look up BSNs in the BRP')"
					:description="
						t(
							'filinq',
							'Ask the BRP for the name and address behind a BSN on an arriving document. Only for intake rules that state a purpose, and only as a suggestion somebody accepts.',
						)
					"
					data-testid="settings-brp-lookup" />
				<div class="setting-item">
					<NcTextField
						:modelValue="
							String(settings.extraction_unattended_threshold)
						"
						type="number"
						min="0.6"
						max="1"
						step="0.01"
						:label="
							t(
								'filinq',
								'Confidence for unattended receipts and invoices',
							)
						"
						:error="!!unattendedThresholdError"
						:helperText="
							unattendedThresholdError
							|| t(
								'filinq',
								'A read receipt or invoice passes without a person only when every field it needs is read at least this sure. Between 0.6 and 1.0; 0.9 by default.',
							)
						"
						data-testid="settings-unattended-threshold"
						@update:modelValue="
							settings.extraction_unattended_threshold = $event
						" />
				</div>
			</NcSettingsSection>

			<IntegrityScanSection v-if="isAdmin" />

			<!-- Finality rules (finish-half-built-capabilities 3.2): the caller of POST /api/document-finality-rules -->
			<DocumentFinalityRuleSettings v-if="isAdmin" />

			<SaveAllBar :saving="saving" :loading="loading" @save="saveAll" />
		</template>

		<template #tab-signing>
			<NcSettingsSection
				:name="t('filinq', 'Digital Signing')"
				:description="
					t(
						'filinq',
						'Configure digital document signing capabilities (eIDAS SES, AdES, QES)',
					)
				">
				<SettingSwitchRow
					v-model="settings.signing_enabled"
					:label="t('filinq', 'Enable Digital Signing')"
					:description="
						t(
							'filinq',
							'Allow users to create and manage digital signing requests',
						)
					" />

				<div class="setting-item">
					<div class="input-field">
						<label for="signing-provider">{{
							t('filinq', 'Signing Provider')
						}}</label>
						<select
							id="signing-provider"
							v-model="settings.signing_provider"
							style="
								padding: 8px;
								border: 1px solid var(--color-border);
								border-radius: var(--border-radius);
								background-color: var(--color-main-background);
								color: var(--color-main-text);
							">
							<option value="native">
								{{ t('filinq', 'Native (built-in SES)') }}
							</option>
							<option value="validsign">
								{{ t('filinq', 'ValidSign') }}
							</option>
							<option v-if="libresignAvailable" value="libresign">
								{{ t('filinq', 'LibreSign (certificate)') }}
							</option>
						</select>
					</div>
					<NcNoteCard
						v-if="
							settings.signing_provider === 'libresign'
							&& !libresignAvailable
						"
						type="error">
						{{
							t(
								'filinq',
								'LibreSign is chosen but the LibreSign app is not enabled. Signing requests fail until you enable it or choose another provider.',
							)
						}}
					</NcNoteCard>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'The signing provider to use for new signing requests',
							)
						}}
					</div>
				</div>

				<SettingSwitchRow
					v-if="settings.signing_provider === 'libresign'"
					v-model="settings.libresign_qualified"
					:label="t('filinq', 'LibreSign certificate is qualified')"
					:description="
						t(
							'filinq',
							'Turn this on only when LibreSign signs with a qualified certificate from a trust service provider. Only then can a request ask for a qualified signature (QES).',
						)
					" />

				<div class="setting-item">
					<div class="input-field">
						<label for="signing-default-level">{{
							t('filinq', 'Default Signature Level')
						}}</label>
						<select
							id="signing-default-level"
							v-model="settings.signing_default_level"
							style="
								padding: 8px;
								border: 1px solid var(--color-border);
								border-radius: var(--border-radius);
								background-color: var(--color-main-background);
								color: var(--color-main-text);
							">
							<option value="SES">
								{{ t('filinq', 'SES: Simple Electronic Signature') }}
							</option>
							<option value="AdES">
								{{
									t(
										'filinq',
										'AdES: Advanced Electronic Signature',
									)
								}}
							</option>
							<option value="QES">
								{{
									t(
										'filinq',
										'QES: Qualified Electronic Signature (PKIoverheid)',
									)
								}}
							</option>
						</select>
					</div>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'The eIDAS signature level applied to new signing requests unless overridden',
							)
						}}
					</div>
				</div>

				<div class="setting-item">
					<div class="input-field">
						<label for="signing-expiry-days">{{
							t('filinq', 'Default Request Expiry (days)')
						}}</label>
						<input
							id="signing-expiry-days"
							v-model.number="settings.signing_request_expiry_days"
							type="number"
							min="1"
							max="365"
							placeholder="30" />
					</div>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'Number of days before an unsigned signing request expires (1–365). Archiefwet requires minimum 10-year audit trail retention.',
							)
						}}
					</div>
				</div>

				<div class="setting-item">
					<div class="input-field">
						<label for="signing-guardian-consent-age">{{
							t('filinq', 'Guardian consent age')
						}}</label>
						<input
							id="signing-guardian-consent-age"
							v-model.number="settings.signing_guardian_consent_age"
							type="number"
							min="1"
							max="21"
							placeholder="16" />
					</div>
					<div class="setting-description">
						{{
							t(
								'filinq',
								'Signers under this age sign only with a parent or guardian on the request. The default is 16, the Dutch age of consent.',
							)
						}}
					</div>
				</div>
			</NcSettingsSection>

			<!-- Waarmerk organisation certificate (document-waarmerk-certification): its own admin endpoint -->
			<WaarmerkSettings v-if="isAdmin" />

			<SigningSourcesSettings v-if="isAdmin" />

			<!-- Signer identity rails (signer-identity-rails): its own admin endpoint -->
			<SignerIdentitySettings v-if="isAdmin" />

			<SaveAllBar :saving="saving" :loading="loading" @save="saveAll" />
		</template>

		<template #tab-archiving>
			<NcSettingsSection
				v-if="isAdmin"
				:name="t('filinq', 'Archiefbeheer')"
				:description="
					t(
						'filinq',
						'Where OpenRegister looks up selectielijst categories and keeps its destruction lists.',
					)
				">
				<ArchivalWiringSettings :registers="availableRegisters" />
			</NcSettingsSection>

			<NcSettingsSection
				:name="t('filinq', 'Woo refusal grounds')"
				:description="
					t(
						'filinq',
						'Where the Woo refusal grounds used for redaction come from.',
					)
				">
				<RefusalGroundsSource />
			</NcSettingsSection>

			<CaseSystemDeliverySettings v-if="isAdmin" />

			<BridgeSourcesSettings v-if="isAdmin" />
		</template>

		<template #tab-mail>
			<EmailIngestionSettings v-if="isAdmin" />

			<MailArchiveImportSettings v-if="isAdmin" />

			<DocumentWebhooksSection v-if="isAdmin" />
		</template>

		<template #tab-privacy>
			<!-- AVG Art. 30 processing-activity register (provided by OpenRegister) -->
			<NcSettingsSection
				v-if="isAdmin"
				:name="t('filinq', 'Processing Activity Register (AVG Art. 30)')"
				:description="
					t(
						'filinq',
						'Filinq\'s document-processing activities are recorded in OpenRegister\'s platform processing-activity register. The Art. 30 register, per-access logging, exports, and access control are provided by OpenRegister; Filinq contributes the four activity categories.',
					)
				"
				docUrl="https://conduction.gitbook.io/filinq-nextcloud/">
				<div v-if="!openRegisterInstalled" class="setting-item">
					<NcNoteCard type="warning">
						{{
							t(
								'filinq',
								'OpenRegister is not installed. The processing-activity register and Art. 30 export are provided by OpenRegister and are unavailable until it is installed.',
							)
						}}
					</NcNoteCard>
				</div>
				<template v-else>
					<!-- Controller-identity record state + configure prompt (OR-PA-1) -->
					<div class="setting-item">
						<NcNoteCard type="info">
							{{
								t(
									'filinq',
									'The verantwoordelijke (controller) identity for the Art. 30 register is maintained centrally in OpenRegister. If it has not been configured, the export still succeeds with identity fields rendered as "not configured". Configure it once in OpenRegister to have it appear on every export.',
								)
							}}
						</NcNoteCard>
						<NcButton
							variant="secondary"
							@click="
								openLink(
									'/index.php/settings/admin/openregister',
									'_blank',
								)
							">
							<template #icon>
								<OpenInNew :size="20" />
							</template>
							{{
								t(
									'filinq',
									'Configure controller identity in OpenRegister',
								)
							}}
						</NcButton>
					</div>

					<!-- Activity catalogue (the four Filinq categories) -->
					<div class="setting-item">
						<div class="setting-label">
							{{ t('filinq', 'Filinq processing activities') }}
						</div>
						<div class="setting-description">
							{{
								t(
									'filinq',
									'Filinq declares four processing activities. They are seeded into OpenRegister as drafts when the Filinq register configuration is imported; activate them in OpenRegister to make Filinq processing attributable in the Art. 30 register.',
								)
							}}
						</div>
						<ul class="processing-activities">
							<li
								v-for="activity in processingActivities"
								:key="activity.code">
								<strong>{{ activity.name }}</strong>
								<span class="processing-meta">{{
									activity.purpose
								}}</span>
								<span class="processing-meta">{{
									t('filinq', 'Retention: {ref}', {
										ref: activity.retention,
									})
								}}</span>
							</li>
						</ul>
					</div>

					<!-- Art. 30 export entry point (delegates to OpenRegister, OR-PA-7) -->
					<div class="setting-item">
						<div class="setting-label">
							{{ t('filinq', 'Art. 30 export') }}
						</div>
						<div class="setting-description">
							{{
								t(
									'filinq',
									"The Art. 30 export and per-subject (betrokkene) inzage extract are produced by OpenRegister, scoped to Filinq's registers, and never contain literal personal data beyond what the data subject is entitled to. Access is restricted to administrators and the privacy officer (FG) group; non-admins are denied.",
								)
							}}
						</div>
						<div class="processing-export-actions">
							<NcButton
								variant="primary"
								@click="openProcessingExport">
								<template #icon>
									<FileExportOutline :size="20" />
								</template>
								{{
									t(
										'filinq',
										'Open processing-activity log in OpenRegister',
									)
								}}
							</NcButton>
							<NcButton
								variant="secondary"
								@click="
									openLink(
										'/index.php/apps/openregister/api/avg/verwerkingen/betrokkene',
										'_blank',
									)
								">
								<template #icon>
									<AccountSearchOutline :size="20" />
								</template>
								{{ t('filinq', 'Per-subject (betrokkene) extract') }}
							</NcButton>
						</div>
						<div class="setting-description">
							<em>{{
								t(
									'filinq',
									'Note: the per-access read log and per-subject extract are available now. The aggregate Art. 30 register export to JSON/CSV/PDF is a forthcoming OpenRegister capability; until it lands, use the read-log query surface above.',
								)
							}}</em>
						</div>
					</div>
				</template>
			</NcSettingsSection>
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import { CnAdminSettingsShell } from '@conduction/nextcloud-vue'
import { getRequestToken } from '@nextcloud/auth'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcSettingsSection,
	NcTextField,
} from '@nextcloud/vue'
import AccountSearchOutline from 'vue-material-design-icons/AccountSearchOutline.vue'
import FileExportOutline from 'vue-material-design-icons/FileExportOutline.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Restart from 'vue-material-design-icons/Restart.vue'
import AnonymiserBackendWarning from '../../components/AnonymiserBackendWarning.vue'
import ArchivalWiringSettings from './ArchivalWiringSettings.vue'
import BridgeSourcesSettings from './BridgeSourcesSettings.vue'
import CaseSystemDeliverySettings from './CaseSystemDeliverySettings.vue'
import DetectionProviderSettings from './DetectionProviderSettings.vue'
import DocumentFinalityRuleSettings from './DocumentFinalityRuleSettings.vue'
import DocumentWebhooksSection from './DocumentWebhooksSection.vue'
import EmailIngestionSettings from './EmailIngestionSettings.vue'
import EntityTypeSelector from './EntityTypeSelector.vue'
import IntegrityScanSection from './IntegrityScanSection.vue'
import MailArchiveImportSettings from './MailArchiveImportSettings.vue'
import ModelFillingSettings from './ModelFillingSettings.vue'
import PageLayoutSettings from './PageLayoutSettings.vue'
import RefusalGroundsSource from './RefusalGroundsSource.vue'
import SaveAllBar from './SaveAllBar.vue'
import SettingSwitchRow from './SettingSwitchRow.vue'
import SignerIdentitySettings from './SignerIdentitySettings.vue'
import SigningSourcesSettings from './SigningSourcesSettings.vue'
import WaarmerkSettings from './WaarmerkSettings.vue'
import {
	backendStateFromSettings,
	emptyBackendState,
} from '../../services/anonymiserBackendState.js'
import { fetchValidatorStatus } from '../../services/conformance.js'
import {
	disallowedSubfolderCharacters,
	isValidSubfolderName,
} from '../../services/outputSubfolder.js'
import {
	defaultOcrLanguages,
	defaultSettings,
	emptyOcrStatus,
	emptyQpdfStatus,
	emptyVeraPdfStatus,
} from '../../services/settingsDefaults.js'
import { initialSections } from '../../services/settingsSections.js'
import { initialTab, settingsTabs } from '../../services/settingsTabs.js'

/** The object types whose register and schema this page binds. */
const OBJECT_TYPES = ['publicationConsent']

/**
 * The Art. 30 processing activity: Anonymisation of documents.
 *
 * @return {{code: string, name: string, purpose: string, retention: string}} The activity, translated.
 */
function anonymisationActivity() {
	return {
		// ⚠️ The four `code` values below deliberately keep the
		// pre-rename `docudesk-` spelling. They are the AVG Art. 30
		// processing-activity CODES declared in
		// lib/Settings/filinq_register.json and already recorded on
		// every OpenRegister read-log row this app has attributed.
		// Renaming them would detach the existing log rows from the
		// catalogue entry that describes them, so an Art. 30 export
		// would silently show an activity with no history and
		// history with no activity.
		code: 'docudesk-anonymisation',
		name: t('filinq', 'Anonymisation of documents'),
		purpose: t(
			'filinq',
			'Pseudonymise / redact personal data detected in documents for Wet Open Overheid publication.',
		),

		retention: t('filinq', 'P7Y (selectielijst category to be confirmed)'),
	}
}

/**
 * The Art. 30 processing activity: OCR text extraction.
 *
 * @return {{code: string, name: string, purpose: string, retention: string}} The activity, translated.
 */
function ocrActivity() {
	return {
		code: 'docudesk-ocr',
		name: t('filinq', 'OCR text extraction'),
		purpose: t(
			'filinq',
			'Extract machine-readable text from scanned documents and images.',
		),

		retention: t('filinq', 'not declared'),
	}
}

/**
 * The Art. 30 processing activity: Document metadata enrichment.
 *
 * @return {{code: string, name: string, purpose: string, retention: string}} The activity, translated.
 */
function metadataEnrichmentActivity() {
	return {
		code: 'docudesk-metadata-enrichment',
		name: t('filinq', 'Document metadata enrichment'),
		purpose: t(
			'filinq',
			'Language detection, keyword extraction, and topic classification.',
		),

		retention: t('filinq', 'not declared'),
	}
}

/**
 * The Art. 30 processing activity: Digital document signing.
 *
 * @return {{code: string, name: string, purpose: string, retention: string}} The activity, translated.
 */
function signingActivity() {
	return {
		code: 'docudesk-signing',
		name: t('filinq', 'Digital document signing'),
		purpose: t(
			'filinq',
			'Maintain a tamper-evident audit trail of electronic signing activities.',
		),

		retention: t('filinq', 'P10Y (Archiefwet 1995 selectielijst cat. 5.1.3)'),
	}
}

export default {
	name: 'Settings',
	components: {
		DocumentWebhooksSection,
		SaveAllBar,
		IntegrityScanSection,
		RefusalGroundsSource,
		ArchivalWiringSettings,
		NcSettingsSection,
		NcNoteCard,
		NcSelect,
		NcButton,
		NcLoadingIcon,
		NcCheckboxRadioSwitch,
		NcTextField,
		CnAdminSettingsShell,
		AnonymiserBackendWarning,
		Plus,
		Restart,
		OpenInNew,
		FileExportOutline,
		AccountSearchOutline,
		EntityTypeSelector,
		DetectionProviderSettings,
		EmailIngestionSettings,
		ModelFillingSettings,
		MailArchiveImportSettings,
		PageLayoutSettings,
		SettingSwitchRow,
		SignerIdentitySettings,
		SigningSourcesSettings,
		BridgeSourcesSettings,
		CaseSystemDeliverySettings,
		DocumentFinalityRuleSettings,
		WaarmerkSettings,
	},

	data() {
		return {
			// The open tab, from the fragment (#detection); the shell reports changes.
			activeTab: initialTab(),
			loading: false,
			saving: false,
			isAdmin: false,
			openRegisterInstalled: false,
			libresignAvailable: false,
			anonymiserBackend: emptyBackendState(),

			settingsData: {},
			availableRegisters: [],
			availableRegistersOptions: { options: [] },
			globalSchemasOptions: {},
			objectTypes: OBJECT_TYPES,
			sections: initialSections(OBJECT_TYPES),
			// True once fetchAll has read the stored register/schema bindings
			// into `sections`. Until then the selects are empty, not cleared.
			bindingsLoaded: false,
			// Propose-grondslag-per-entity-type: curated entity types, the
			// available base records, and the operator-configured mapping
			// (entity type → base slug[]). All supplied by the settings GET.
			grondslagEntityTypes: [],
			grondslagBases: [],
			entityTypeBases: {},
			// Entity types enabled for automatic detection (all-on by default).
			// An empty or complete selection means "detect all types".
			enabledEntityTypes: [],
			settings: defaultSettings(),

			// Editable JSON text backing 'filinq.confidentiality.label_vocabulary'
			// — kept separate from `settings` so an in-progress edit can be
			// invalid JSON without corrupting the object that gets submitted.
			confidentialityVocabularyText: '',
			confidentialityVocabularyError: null,
			ocrLanguages: defaultOcrLanguages(),
			ocrStatus: emptyOcrStatus(),
			qpdfStatus: emptyQpdfStatus(),
			veraPdfStatus: emptyVeraPdfStatus(),
		}
	},

	computed: {
		/**
		 * The tab strip of board FqSettings (hydra admin-settings-tabs, filinq row). Tab ids are the
		 * fragment, so they stay as they are once shipped.
		 *
		 * @return {Array<{id: string, label: string}>} The tabs, General first.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-page-groups-its-sections-in-tabs
		 */
		tabs() {
			return settingsTabs()
		},

		/**
		 * The path under the title: Administration settings / Filinq / <open tab>.
		 *
		 * @return {Array<{label: string, href?: string}>} The crumbs, the first linking back to the server's administration settings.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-page-groups-its-sections-in-tabs
		 */
		breadcrumbs() {
			const open =
				this.tabs.find((tab) => tab.id === this.activeTab) || this.tabs[0]
			return [
				{
					label: t('filinq', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Filinq' },
				{ label: open.label },
			]
		},

		/**
		 * Why the unattended confidence threshold cannot be saved, or '' when it can.
		 *
		 * @return {string} Localised reason.
		 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/tasks.md#task-3.3
		 */
		unattendedThresholdError() {
			const raw = String(
				this.settings.extraction_unattended_threshold ?? '',
			).trim()
			const value = Number(raw)
			if (raw === '' || !Number.isFinite(value) || value < 0.6 || value > 1) {
				return t('filinq', 'Choose a value between 0.6 and 1.0.')
			}
			return ''
		},

		/**
		 * Why the output subfolder name cannot be saved, or '' when it can.
		 *
		 * @return {string} Localised reason.
		 * @spec openspec/changes/archive/2026-11-25-anonymisation-batch-output-folder-layout/tasks.md#task-2
		 */
		outputSubfolderError() {
			const name = this.settings['anonymisation.output_subfolder_name'] || ''
			if (name === '') {
				return t('filinq', 'Enter a name for the subfolder.')
			}
			if (isValidSubfolderName(name)) {
				return ''
			}
			return t('filinq', 'The subfolder name cannot contain: {characters}', {
				characters: disallowedSubfolderCharacters(name)
					.map((c) => (c === ' ' ? '␣' : c))
					.join(' '),
			})
		},

		/**
		 * The four-eyes choices (REQ-SET-12), the default first.
		 *
		 * @return {Array<{value: string, label: string}>} The radio options.
		 * @spec openspec/changes/archive/2026-11-20-redaction-four-eyes-setting/tasks.md#task-4
		 */
		fourEyesOptions() {
			return [
				{ value: 'woo', label: t('filinq', 'Only for Woo cases') },
				{ value: 'always', label: t('filinq', 'Always') },
				{ value: 'off', label: t('filinq', 'Off') },
			]
		},

		/**
		 * The choices for the default output format of anonymised documents.
		 *
		 * @return {Array<{value: string, label: string}>} Radio options, in display order.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		outputFormatOptions() {
			return [
				{
					value: 'pdf-only',
					label: t(
						'filinq',
						'PDF only: delete the native anonymised file (recommended)',
					),
				},
				{
					value: 'pdf',
					label: t('filinq', 'PDF and native file (keep both)'),
				},
				{
					value: 'preserve',
					label: t('filinq', 'Native format only (no PDF conversion)'),
				},
			]
		},

		// `base` records as NcSelect options (value = slug, label = name).
		grondslagBaseOptions() {
			return (this.grondslagBases || []).map((base) => ({
				value: base.slug,
				label: base.name,
			}))
		},

		/**
		 * The four Filinq processing activities surfaced in the AVG Art. 30
		 * compliance section. Mirrors the x-openregister-processing catalogue
		 * annotations in lib/Settings/filinq_register.json (authoring source
		 * of truth); the register itself is owned and rendered by OpenRegister.
		 *
		 * @return {Array<{code: string, name: string, purpose: string, retention: string}>} Catalogue rows.
		 * @spec openspec/specs/processing-activity-export/spec.md
		 */
		processingActivities() {
			return [
				anonymisationActivity(),
				ocrActivity(),
				metadataEnrichmentActivity(),
				signingActivity(),
			]
		},
	},

	/**
	 * Load the settings and the PDF/A validator's status.
	 *
	 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-3.2
	 */
	mounted() {
		this.fetchAll()
		this.fetchValidatorStatus()
	},

	methods: {
		/**
		 * Read the PDF/A validator's status for its row.
		 *
		 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-3.2
		 */
		async fetchValidatorStatus() {
			try {
				this.veraPdfStatus = await fetchValidatorStatus()
			} catch {
				// Left as "not installed": the row then says so.
			}
		},

		// Currently-selected base options for an entity type, derived from
		// the slug[] mapping so the multi-select reflects saved state.
		selectedBasesFor(entityType) {
			const slugs = this.entityTypeBases[entityType] || []
			return this.grondslagBaseOptions.filter((option) =>
				slugs.includes(option.value),
			)
		},

		// Persist a multi-select change back to the slug[] mapping. Replacing
		// the object (rather than mutating a key) keeps Vue 2 reactivity.
		onBasesChange(entityType, selectedOptions) {
			const slugs = (selectedOptions || []).map((option) => option.value)
			const next = { ...this.entityTypeBases }
			if (slugs.length === 0) {
				delete next[entityType]
			} else {
				next[entityType] = slugs
			}
			this.entityTypeBases = next
		},

		/**
		 * Reset the selected schema when the register for a type changes.
		 *
		 * @param type
		 * @spec openspec/specs/admin-settings/spec.md#requirement-openregister-integration-configuration-req-set-02
		 */
		onRegisterChange(type) {
			this.sections = {
				...this.sections,
				[type]: {
					...this.sections[type],
					selectedSchema: '',
				},
			}
		},

		/**
		 * Load all settings, available registers and OpenRegister status.
		 *
		 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
		 */
		fetchAll() {
			this.loading = true
			fetch('/index.php/apps/filinq/api/settings?include=registers', {
				method: 'GET',
			})
				.then((response) => response.json())
				.then((data) => {
					this.openRegisterInstalled = data.openRegisters
					this.libresignAvailable = data.libresignAvailable === true
					this.isAdmin = data.isAdmin ?? false
					this.settingsData = data
					this.availableRegisters = data.availableRegisters

					// Backend warning state.
					if (data.anonymiserBackend) {
						this.anonymiserBackend = backendStateFromSettings(
							data.anonymiserBackend,
						)
					}

					// Update local settings
					this.settings.publication_objection_period_days =
						data.publication_objection_period_days ?? 28
					this.settings.enable_language_detection =
						data.enable_language_detection ?? true
					this.settings.enable_keyword_extraction =
						data.enable_keyword_extraction ?? true
					this.settings.enable_topic_classification =
						data.enable_topic_classification ?? true
					this.settings.enable_contract_term_extraction =
						data.enable_contract_term_extraction ?? true
					this.settings.enable_inbound_classification =
						data.enable_inbound_classification ?? true
					this.settings.ocr_enabled = data.ocr_enabled ?? true
					this.settings.ocr_on_arrival = data.ocr_on_arrival ?? true
					this.settings['intake.brp_lookup_enabled'] =
						data['intake.brp_lookup_enabled'] === true
					this.settings.ocr_dpi = data.ocr_dpi ?? 300
					// Signing settings
					this.settings.signing_enabled =
						data.signing_enabled === '1' || data.signing_enabled === true
					this.settings.signing_provider =
						data.signing_provider || 'native'
					this.settings.libresign_qualified =
						data.libresign_qualified === true
						|| data.libresign_qualified === '1'
					this.settings.signing_default_level =
						data.signing_default_level || 'SES'
					this.settings.signing_request_expiry_days =
						parseInt(data.signing_request_expiry_days, 10) || 30
					this.settings.signing_guardian_consent_age =
						parseInt(data.signing_guardian_consent_age, 10) || 16
					this.settings.extraction_unattended_threshold =
						data.extraction_unattended_threshold ?? '0.9'
					this.settings['filinq.anonymisation.default_output_format'] =
						data['filinq.anonymisation.default_output_format']
						?? 'pdf-only'
					this.settings['anonymisation.output_subfolder_name'] =
						data['anonymisation.output_subfolder_name'] || 'anonymised'
					this.settings['filinq.review.certain_from'] =
						data['filinq.review.certain_from'] ?? 0.85
					this.settings.redaction_four_eyes = [
						'woo',
						'always',
						'off',
					].includes(data.redaction_four_eyes)
						? data.redaction_four_eyes
						: 'woo'
					this.settings['woo.default_publisher'] =
						data['woo.default_publisher'] || ''
					// Entity types enabled for automatic detection (all-on by default).
					this.enabledEntityTypes =
						data['filinq.anonymisation.enabled_entity_types'] || []

					// files-confidential-labels — read-only signal settings.
					this.settings['filinq.confidentiality.prioritise_analysis'] =
						data['filinq.confidentiality.prioritise_analysis'] ?? false
					this.settings['filinq.confidentiality.label_vocabulary'] = data[
						'filinq.confidentiality.label_vocabulary'
					] || {
						Public: 0,
						Internal: 1,
						Confidential: 2,
						Secret: 3,
					}
					this.confidentialityVocabularyText = JSON.stringify(
						this.settings['filinq.confidentiality.label_vocabulary'],
						null,
						2,
					)

					// Parse OCR languages
					const ocrLangStr = data.ocr_languages || 'nld+eng'
					const activeLangs = ocrLangStr.split('+')
					this.ocrLanguages = {
						nld: activeLangs.includes('nld'),
						eng: activeLangs.includes('eng'),
						deu: activeLangs.includes('deu'),
						fra: activeLangs.includes('fra'),
					}

					// OCR status
					this.ocrStatus = data.ocrStatus || {
						tesseractAvailable: false,
						tesseractVersion: null,
					}
					this.qpdfStatus = data.qpdfStatus || emptyQpdfStatus()

					// Grondslag-per-entity-type: selectable types, available
					// bases, and the saved mapping (object keyed by type).
					this.grondslagEntityTypes = data.grondslagEntityTypes || []
					this.grondslagBases = data.grondslagBases || []
					this.entityTypeBases =
						data['filinq.grondslagen.entity_type_bases'] || {}

					// Build available registers options
					this.availableRegistersOptions = {
						options: (data.availableRegisters || []).map((register) => ({
							value: register.id.toString(),
							label: register.title,
						})),
					}

					// Build global schemas options per register
					this.globalSchemasOptions = {}
					;(data.availableRegisters || []).forEach((register) => {
						if (register.schemas) {
							this.globalSchemasOptions[register.id.toString()] = {
								options: register.schemas
									.filter((schema) => typeof schema === 'object')
									.map((schema) => ({
										value: schema.id.toString(),
										label: schema.title,
									})),
							}
						}
					})

					// Initialize sections
					const newSections = {}
					this.objectTypes.forEach((type) => {
						newSections[type] = {
							selectedRegister:
								this.availableRegistersOptions.options.find(
									(option) =>
										option.value
										=== data.configuration?.[`${type}_register`],
								) || '',
							selectedSchema: '',
							loading: false,
						}

						if (
							data.configuration?.[`${type}_register`]
							&& data.configuration?.[`${type}_schema`]
						) {
							const regId = data.configuration[`${type}_register`]
							const opts = this.globalSchemasOptions[regId]
							if (opts) {
								const schemaOption = opts.options.find(
									(opt) =>
										opt.value
										=== data.configuration[`${type}_schema`],
								)
								newSections[type].selectedSchema = schemaOption || ''
							}
						}
					})

					this.sections = newSections
					this.bindingsLoaded = true
					this.loading = false
				})
				.catch((err) => {
					console.error(err)
					this.loading = false
				})
		},

		/**
		 * Save the register/schema configuration for a single object type.
		 *
		 * @param type
		 * @spec openspec/specs/admin-settings/spec.md#requirement-openregister-integration-configuration-req-set-02
		 */
		saveConfig(type) {
			this.sections[type].loading = true
			this.saving = true

			const payload = {
				[`${type}_register`]:
					this.sections[type].selectedRegister?.value || '',

				[`${type}_schema`]: this.sections[type].selectedSchema?.value || '',
				[`${type}_source`]: 'openregister',
			}

			fetch('/index.php/apps/filinq/api/settings', {
				method: 'POST',
				headers: {
					requesttoken: getRequestToken(),
					'Content-Type': 'application/json',
				},
				body: JSON.stringify(payload),
			})
				.then((response) => response.json())
				.then(() => {
					showSuccess(t('filinq', 'Configuration saved'))
				})
				.catch((err) => {
					console.error(err)
					showError(t('filinq', 'Failed to save configuration'))
				})
				.finally(() => {
					this.saving = false
					this.sections[type].loading = false
				})
		},

		/**
		 * Save all Filinq settings (consent period, feature toggles, OCR, registers).
		 *
		 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
		 */
		saveAll() {
			if (this.outputSubfolderError) {
				showError(this.outputSubfolderError)
				return
			}

			if (this.unattendedThresholdError) {
				showError(this.unattendedThresholdError)
				return
			}

			this.saving = true

			// Build OCR language string from checkboxes
			const ocrLangs =
				Object.entries(this.ocrLanguages)
					.filter(([, enabled]) => enabled)
					.map(([lang]) => lang)
					.join('+') || 'eng'

			const payload = {
				publication_objection_period_days: String(
					this.settings.publication_objection_period_days,
				),

				enable_language_detection: this.settings.enable_language_detection
					? '1'
					: '0',

				enable_keyword_extraction: this.settings.enable_keyword_extraction
					? '1'
					: '0',

				enable_topic_classification: this.settings
					.enable_topic_classification
					? '1'
					: '0',

				enable_contract_term_extraction: this.settings
					.enable_contract_term_extraction
					? '1'
					: '0',

				enable_inbound_classification: this.settings
					.enable_inbound_classification
					? '1'
					: '0',

				ocr_enabled: this.settings.ocr_enabled ? '1' : '0',
				ocr_on_arrival: this.settings.ocr_on_arrival ? '1' : '0',
				'intake.brp_lookup_enabled': this.settings[
					'intake.brp_lookup_enabled'
				]
					? '1'
					: '0',

				ocr_languages: ocrLangs,
				ocr_dpi: String(this.settings.ocr_dpi),
				signing_enabled: this.settings.signing_enabled ? '1' : '0',
				signing_provider: this.settings.signing_provider || 'native',
				libresign_qualified: this.settings.libresign_qualified ? '1' : '0',
				signing_default_level: this.settings.signing_default_level || 'SES',
				signing_request_expiry_days: String(
					this.settings.signing_request_expiry_days || 30,
				),

				signing_guardian_consent_age: String(
					this.settings.signing_guardian_consent_age || 16,
				),

				extraction_unattended_threshold: String(
					this.settings.extraction_unattended_threshold,
				).trim(),

				'filinq.anonymisation.default_output_format': [
					'pdf-only',
					'pdf',
					'preserve',
				].includes(
					this.settings['filinq.anonymisation.default_output_format'],
				)
					? this.settings['filinq.anonymisation.default_output_format']
					: 'pdf-only',

				'anonymisation.output_subfolder_name':
					this.settings['anonymisation.output_subfolder_name'],

				// Refused by the backend below OpenRegister's detection floor.
				'filinq.review.certain_from': Number(
					this.settings['filinq.review.certain_from'],
				),

				redaction_four_eyes: this.settings.redaction_four_eyes || 'woo',

				'woo.default_publisher': (
					this.settings['woo.default_publisher'] || ''
				).trim(),

				// Sent as an object; the backend json-encodes it for storage.
				'filinq.grondslagen.entity_type_bases': this.entityTypeBases,
				// Sent as an array; the backend json-encodes it for storage.
				'filinq.anonymisation.enabled_entity_types': this.enabledEntityTypes,

				// files-confidential-labels — off by default; reorders analysis
				// only, never gates/blocks/redacts (design.md D3).
				'filinq.confidentiality.prioritise_analysis': this.settings[
					'filinq.confidentiality.prioritise_analysis'
				]
					? '1'
					: '0',

				// Sent as an object; the backend json-encodes it for storage.
				'filinq.confidentiality.label_vocabulary':
					this.settings['filinq.confidentiality.label_vocabulary'],
			}

			// Add register/schema configs, but only once they were loaded. Before
			// that the selects are merely empty: sending '' would wipe every
			// stored binding (publicationConsent_register went blank when the
			// page was saved before `?include=registers` answered, live
			// 30 Nov 2026, and every consent write then answered 400).
			if (this.bindingsLoaded) {
				this.objectTypes.forEach((type) => {
					payload[`${type}_register`] =
						this.sections[type]?.selectedRegister?.value || ''
					payload[`${type}_schema`] =
						this.sections[type]?.selectedSchema?.value || ''
					payload[`${type}_source`] = 'openregister'
				})
			}

			fetch('/index.php/apps/filinq/api/settings', {
				method: 'POST',
				headers: {
					requesttoken: getRequestToken(),
					'Content-Type': 'application/json',
				},
				body: JSON.stringify(payload),
			})
				.then(async (response) => {
					// A refused value comes back as 400 with an `error`; it
					// must not read as saved.
					const body = await response.json().catch(() => ({}))
					if (!response.ok) {
						throw new Error(body.error || response.statusText)
					}
				})
				.then(() => {
					showSuccess(t('filinq', 'All settings saved successfully'))
				})
				.catch((err) => {
					console.error(err)
					showError(t('filinq', 'Failed to save settings'))
				})
				.finally(() => {
					this.saving = false
				})
		},

		/**
		 * Validate + commit the edited confidentiality-label vocabulary JSON.
		 *
		 * Parses `confidentialityVocabularyText` on blur; a valid object of
		 * string keys to numeric levels replaces
		 * `settings['filinq.confidentiality.label_vocabulary']` (submitted
		 * by `saveAll`). Invalid JSON shows an inline error and leaves the
		 * previously-saved vocabulary untouched (files-confidential-labels).
		 *
		 * @spec openspec/specs/files-confidential-labels/spec.md#requirement-read-a-files-confidentiality-label-availability-guarded-req-ddfcl-001
		 */
		onConfidentialityVocabularyBlur() {
			let parsed
			try {
				parsed = JSON.parse(this.confidentialityVocabularyText)
			} catch {
				this.confidentialityVocabularyError = t(
					'filinq',
					'Invalid JSON. The previous vocabulary was kept.',
				)
				return
			}

			if (
				parsed === null
				|| typeof parsed !== 'object'
				|| Array.isArray(parsed)
			) {
				this.confidentialityVocabularyError = t(
					'filinq',
					'Expected a JSON object mapping label names to numbers.',
				)
				return
			}

			this.confidentialityVocabularyError = null
			this.settings['filinq.confidentiality.label_vocabulary'] = parsed
		},

		/**
		 * Handle the anonymiser backend warning being dismissed.
		 * Hides the banner immediately without a page reload.
		 *
		 * @spec openspec/changes/archive/2026-06-14-anonymiser-backend-warning/tasks.md#task-8
		 */
		onAnonymiserWarningDismissed() {
			this.anonymiserBackend = {
				...this.anonymiserBackend,
				showWarning: false,
				warningDismissed: true,
			}
		},

		/**
		 * Re-enable the anonymiser backend warning by calling the reset endpoint.
		 * Clears the per-admin dismissal flag; the banner appears on the next load.
		 *
		 * @spec openspec/changes/archive/2026-06-14-anonymiser-backend-warning/tasks.md#task-8
		 */
		async resetAnonymiserWarning() {
			try {
				const response = await fetch(
					'/index.php/apps/filinq/api/admin/anonymiser-warning/reset',
					{ method: 'POST', headers: { requesttoken: getRequestToken() } },
				)
				if (response.ok === false) {
					throw new Error('HTTP ' + response.status)
				}
				this.anonymiserBackend = {
					...this.anonymiserBackend,
					warningDismissed: false,
					showWarning: this.anonymiserBackend.warning !== null,
				}
			} catch (err) {
				showError(
					t('filinq', 'Failed to reset the anonymiser backend warning'),
				)
			}
		},

		/**
		 * Open an external documentation/configuration link.
		 *
		 * @param url
		 * @param target
		 * @spec openspec/specs/admin-settings/spec.md#requirement-external-documentation-urls-req-set-09
		 */
		openLink(url, target = '') {
			window.open(url, target)
		},

		/**
		 * Open OpenRegister's AVG per-access processing log (verwerkingenlogging)
		 * scoped to Filinq's registers. The export and access control are
		 * provided by OpenRegister (OR-PA-7/OR-PA-8); Filinq only deep-links.
		 *
		 * @spec openspec/specs/processing-activity-export/spec.md#requirement-the-admin-ui-must-surface-the-platform-register-scoped-to-filinq
		 */
		openProcessingExport() {
			const registers = ['document', 'signing', 'dossier', 'consent']
				.map((slug) => `register[]=${encodeURIComponent(slug)}`)
				.join('&')
			this.openLink(
				`/index.php/apps/openregister/api/avg/verwerkingen?${registers}`,
				'_blank',
			)
		},
	},
}
</script>

<style scoped src="./settingItem.css"></style>

<style scoped>
.selectionContainer {
	display: grid;
	gap: 5px;
	grid-template-columns: 1fr;
}

.selectionContainer > * {
	margin-block-end: 10px;
}

.input-field {
	margin-bottom: 8px;
}

.input-field label {
	display: block;
	margin-bottom: 5px;
	font-weight: bold;
	color: var(--color-main-text);
}

.input-field input {
	width: 100%;
	max-width: 200px;
	padding: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
}

.confidentiality-vocabulary-input {
	width: 100%;
	max-width: 420px;
	padding: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	font-family: var(--font-face-monospace, monospace);
	resize: vertical;
}

.ocr-languages {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 4px 0;
}

.processing-activities {
	list-style: none;
	margin: 8px 0 0;
	padding: 0;
}

.processing-activities li {
	display: flex;
	flex-direction: column;
	gap: 2px;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
}

.processing-meta {
	color: var(--color-text-lighter);
	font-size: 0.9em;
}

.processing-export-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 4px 0;
}
</style>
