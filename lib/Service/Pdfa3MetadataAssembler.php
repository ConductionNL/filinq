<?php

/**
 * PDF/A-3 Metadata Assembler
 *
 * Owns the MDTO/archival metadata half of PDF/A-3 assembly: applying the
 * standard document properties through mPDF's setters, folding every other
 * caller-supplied key into an XMP RDF sidecar block, and turning the
 * caller's attachments (plus an auto-generated MDTO XML sidecar) into the
 * associated-file records mPDF embeds.
 *
 * Extracted from Pdfa3ConversionService so that service keeps to converter
 * orchestration (mPDF configuration, rendering, guardrails) while metadata
 * serialisation lives in one cohesive place.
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
 *
 * @spec openspec/specs/pdfa3-conversion/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DOMDocument;
use DOMElement;
use Mpdf\Mpdf;
use OCA\Filinq\Exception\Pdfa3ConversionException;
use OCP\IAppConfig;

/**
 * Serialises MDTO/archival metadata into a PDF/A-3 document's XMP packet
 * and embedded-attachment set.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/pdfa3-conversion/spec.md
 */
class Pdfa3MetadataAssembler {

	/**
	 * App identifier used for IAppConfig reads.
	 */
	private const APP_ID = 'filinq';

	/**
	 * App config key: maximum size of a single embedded attachment, in bytes.
	 */
	private const CFG_MAX_ATTACHMENT_BYTES = 'filinq.pdfa3.max_attachment_bytes';

	/**
	 * Default cap: 20 MiB per attachment.
	 */
	private const DEFAULT_MAX_ATTACHMENT_BYTES = 20971520;

	/**
	 * Metadata keys handled by dedicated mPDF setters; every other key
	 * in the caller-supplied metadata array is folded into the MDTO
	 * XMP sidecar block instead of being silently dropped.
	 *
	 * @var array<int, string>
	 */
	private const STANDARD_METADATA_KEYS = [
		'title',
		'author',
		'creator',
		'subject',
		'keywords',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Tenant configuration provider.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {

	}//end __construct()

	/**
	 * Apply title/author/subject/keywords via mPDF's dedicated setters
	 * and fold every other metadata key into an MDTO XMP sidecar block
	 * via SetAdditionalXmpRdf() so archival fields (identifier,
	 * caseReference, archiefvormer, aggregatieniveau, ...) are
	 * genuinely part of the PDF/A-3's XMP packet, not just crammed
	 * into /Keywords.
	 *
	 * @param Mpdf $mpdf Target document.
	 * @param array<string,mixed> $metadata Caller-supplied metadata.
	 * @param string $defaultTitle Fallback title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md
	 */
	public function applyMetadata(Mpdf $mpdf, array $metadata, string $defaultTitle): void {
		$title = (string)($metadata['title'] ?? $defaultTitle);
		if ($title !== '') {
			$mpdf->SetTitle($title);
		}

		$author = (string)($metadata['author'] ?? $metadata['creator'] ?? 'Filinq');
		$mpdf->SetAuthor($author);
		$mpdf->SetCreator('Filinq PDF/A-3 Conversion');

		if (isset($metadata['subject']) === true) {
			$mpdf->SetSubject((string)$metadata['subject']);
		}

		if (isset($metadata['keywords']) === true) {
			$keywords = $metadata['keywords'];
			if (is_array($keywords) === true) {
				$keywords = implode(', ', $keywords);
			}

			$mpdf->SetKeywords((string)$keywords);
		}

		$xmp = $this->buildMdtoXmpRdf(metadata: $metadata);
		if ($xmp !== '') {
			$mpdf->SetAdditionalXmpRdf($xmp);
		}

	}//end applyMetadata()

	/**
	 * Validate and normalise caller-supplied attachments, and append an
	 * auto-generated MDTO metadata sidecar (XML) when metadata was
	 * given and the caller did not already supply one — this is the
	 * concrete realisation of PDF/A-3's embedded-attachment feature.
	 *
	 * @param array<int,array<string,mixed>> $attachments Caller-supplied attachments.
	 * @param array<string,mixed> $metadata MDTO/archival metadata.
	 *
	 * @return array<int,array<string,mixed>> mPDF-shaped associated-file records.
	 *
	 * @throws Pdfa3ConversionException REASON_ATTACHMENT_TOO_LARGE.
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md
	 */
	public function buildAssociatedFiles(array $attachments, array $metadata): array {
		$maxAttachmentBytes = $this->resolveMaxAttachmentBytes();
		$files = [];
		foreach ($attachments as $attachment) {
			$files[] = $this->associatedFile(attachment: $attachment, maxAttachmentBytes: $maxAttachmentBytes);
		}

		$hasXmlSidecar = $this->hasXmlFile(files: $files);
		if (empty($metadata) === false && $hasXmlSidecar === false) {
			$files[] = [
				'content' => $this->buildMetadataSidecarXml(metadata: $metadata),
				'name' => 'mdto-metadata.xml',
				'mime' => 'text/xml',
				'description' => 'MDTO/archival metadata for this document',
				'AFRelationship' => 'Source',
			];
		}

		return $files;
	}//end buildAssociatedFiles()

	/**
	 * One caller-supplied attachment as an mPDF associated-file record.
	 *
	 * @param array<string,mixed> $attachment The attachment.
	 * @param int $maxAttachmentBytes The size cap.
	 *
	 * @return array<string,string> The record.
	 *
	 * @throws Pdfa3ConversionException REASON_ATTACHMENT_TOO_LARGE.
	 */
	private function associatedFile(array $attachment, int $maxAttachmentBytes): array {
		$content = (string)($attachment['content'] ?? '');
		if (strlen($content) > $maxAttachmentBytes) {
			throw $this->attachmentTooLarge(attachment: $attachment, bytes: ['size' => strlen($content), 'cap' => $maxAttachmentBytes]);
		}

		return [
			'content' => $content,
			'name' => (string)($attachment['name'] ?? 'attachment.bin'),
			'mime' => (string)($attachment['mime'] ?? 'application/octet-stream'),
			'description' => (string)($attachment['description'] ?? ''),
			'AFRelationship' => (string)($attachment['AFRelationship'] ?? 'Supplement'),
		];
	}//end associatedFile()

	/**
	 * The refusal for an attachment over the configured size cap.
	 *
	 * @param array<string, mixed> $attachment The attachment.
	 * @param array<string, int>   $bytes      Its size in bytes (size) and the configured cap in bytes (cap).
	 *
	 * @return Pdfa3ConversionException The refusal to throw.
	 *
	 * @spec openspec/specs/pdfa3-conversion/spec.md
	 */
	private function attachmentTooLarge(array $attachment, array $bytes): Pdfa3ConversionException {
		return new Pdfa3ConversionException(
			reason: Pdfa3ConversionException::REASON_ATTACHMENT_TOO_LARGE,
			message: sprintf(
				'Attachment "%s" (%d bytes) exceeds the configured cap (%d bytes).',
				($attachment['name'] ?? '(unnamed)'),
				$bytes['size'],
				$bytes['cap']
			),
			adminHint: sprintf('Increase %s in app config, or omit this attachment.', self::CFG_MAX_ATTACHMENT_BYTES),
			code: 413
		);

	}//end attachmentTooLarge()

	/**
	 * Whether any record is an XML file, by its name.
	 *
	 * @param array<int,array<string,string>> $files The records.
	 *
	 * @return bool True when a name ends in .xml, in any case.
	 */
	private function hasXmlFile(array $files): bool {
		foreach ($files as $file) {
			if (str_ends_with(strtolower($file['name']), '.xml') === true) {
				return true;
			}
		}

		return false;
	}//end hasXmlFile()

	/**
	 * Serialise every non-standard metadata key into a custom XMP RDF
	 * description block under the `docudesk` namespace. Values are
	 * HTML/XML-escaped; keys are sanitised to valid XML local names.
	 *
	 * ⚠️ THE XMP NAMESPACE URI AND PREFIX STAY `docudesk` ACROSS THE FILINQ
	 * RENAME. An XML namespace URI is an IDENTIFIER, not an address: it is
	 * baked into the XMP packet of every PDF/A-3 this app has already produced,
	 * and an MDTO/archival consumer matches archival fields BY that URI.
	 * Changing it does not rename the vocabulary — it declares a DIFFERENT one,
	 * so files produced before and after the rename stop being readable by the
	 * same rule, and an e-depot keyed on the old URI silently sees no archival
	 * metadata at all on new deliveries. Nothing in this repo reads the packet
	 * back, so no test would catch it. Moving the vocabulary is a versioned
	 * MDTO-profile decision, not part of a rebrand.
	 *
	 * @param array<string,mixed> $metadata Caller-supplied metadata.
	 *
	 * @return string RDF/XML fragment, or '' when no archival fields were given.
	 */
	private function buildMdtoXmpRdf(array $metadata): string {
		$archivalFields = array_diff_key($metadata, array_flip(self::STANDARD_METADATA_KEYS));
		if (empty($archivalFields) === true) {
			return '';
		}

		$fields = $this->textFields(metadata: $archivalFields);
		if (empty($fields) === true) {
			return '';
		}

		return $this->buildExtensionSchema(tags: array_column($fields, 'tag')) . $this->valueBlock(fields: $fields);
	}//end buildMdtoXmpRdf()

	/**
	 * The description that holds the archival field values.
	 *
	 * @param array<int,array{tag: string, text: string}> $fields The fields.
	 *
	 * @return string RDF/XML description.
	 */
	private function valueBlock(array $fields): string {
		$xml = '   <rdf:Description rdf:about="" xmlns:docudesk="https://www.docudesk.app/ns/mdto/1.0/">' . "\n";
		foreach ($fields as $field) {
			$xml .= $this->fieldXml(field: $field);
		}

		return $xml . '   </rdf:Description>' . "\n";
	}//end valueBlock()

	/**
	 * One archival field as an XMP element.
	 *
	 * @param array{tag: string, text: string} $field The field.
	 *
	 * @return string The element and its line break.
	 */
	private function fieldXml(array $field): string {
		$escaped = htmlspecialchars($field['text'], (ENT_QUOTES | ENT_XML1), 'UTF-8');

		return '    <docudesk:' . $field['tag'] . '>' . $escaped . '</docudesk:' . $field['tag'] . '>' . "\n";
	}//end fieldXml()

	/**
	 * The PDF/A extension schema that declares the archival namespace.
	 *
	 * PDF/A-3b (rules 6.6.2.3.1-1 and 6.6.2.3.1-2) refuses an XMP property in a
	 * namespace the standard does not define unless the packet declares it, so
	 * every archival field written is declared here as a text property.
	 *
	 * @param array<int,string> $tags The local names of the archival fields written.
	 *
	 * @return string RDF/XML description holding the extension schema.
	 */
	private function buildExtensionSchema(array $tags): string {
		$xml  = '   <rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/"';
		$xml .= ' xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#"';
		$xml .= ' xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">' . "\n";
		$xml .= '    <pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">' . "\n";
		$xml .= '     <pdfaSchema:schema>MDTO archival metadata</pdfaSchema:schema>' . "\n";
		$xml .= '     <pdfaSchema:namespaceURI>https://www.docudesk.app/ns/mdto/1.0/</pdfaSchema:namespaceURI>' . "\n";
		$xml .= '     <pdfaSchema:prefix>docudesk</pdfaSchema:prefix>' . "\n";
		$xml .= '     <pdfaSchema:property><rdf:Seq>' . "\n" . $this->propertyDeclarations(tags: $tags);
		$xml .= '     </rdf:Seq></pdfaSchema:property>' . "\n";
		$xml .= '    </rdf:li></rdf:Bag></pdfaExtension:schemas>' . "\n";

		return $xml . '   </rdf:Description>' . "\n";
	}//end buildExtensionSchema()

	/**
	 * One text property declaration per distinct tag.
	 *
	 * @param array<int,string> $tags The local names of the archival fields written.
	 *
	 * @return string The declarations, one per line.
	 */
	private function propertyDeclarations(array $tags): string {
		$xml = '';
		foreach (array_unique($tags) as $tag) {
			$xml .= '      <rdf:li rdf:parseType="Resource"><pdfaProperty:name>' . $tag . '</pdfaProperty:name>';
			$xml .= '<pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category>';
			$xml .= '<pdfaProperty:description>Archival metadata field ' . $tag . '</pdfaProperty:description></rdf:li>' . "\n";
		}

		return $xml;
	}//end propertyDeclarations()

	/**
	 * Serialise the MDTO/archival metadata array into a small XML
	 * document for embedding as a PDF/A-3 attachment (the "source/XML
	 * alongside" pattern the A-3 conformance level exists for).
	 *
	 * @param array<string,mixed> $metadata Caller-supplied metadata.
	 *
	 * @return string UTF-8 XML document.
	 */
	private function buildMetadataSidecarXml(array $metadata): string {
		$doc = new DOMDocument(version: '1.0', encoding: 'UTF-8');
		$doc->formatOutput = true;

		// Root element name pinned to the pre-rename spelling for the same
		// reason as the XMP namespace above: it is the document element of a
		// sidecar XML already embedded in every PDF/A-3 this app has shipped.
		$root = $doc->createElement('docudeskMetadata');
		$doc->appendChild($root);

		$this->appendFields(root: $root, metadata: $metadata);

		$xml = $doc->saveXML();
		if ($xml === false) {
			return '';
		}

		return $xml;
	}//end buildMetadataSidecarXml()

	/**
	 * Add one element per writable metadata field to the sidecar's root, in order.
	 *
	 * @param DOMElement          $root     The sidecar's document element.
	 * @param array<string,mixed> $metadata Caller-supplied metadata.
	 *
	 * @return void
	 */
	private function appendFields(DOMElement $root, array $metadata): void {
		$doc = $root->ownerDocument;
		foreach ($this->textFields(metadata: $metadata) as $field) {
			$element = $doc->createElement($field['tag']);
			$element->appendChild($doc->createTextNode($field['text']));
			$root->appendChild($element);
		}
	}//end appendFields()

	/**
	 * Every metadata field that can be written out: its key as an XML local
	 * name and its value as text, in order. A key with nothing usable left
	 * and a value that cannot be JSON-encoded are left out.
	 *
	 * @param array<string,mixed> $metadata Caller-supplied metadata.
	 *
	 * @return array<int,array{tag: string, text: string}> The fields.
	 */
	private function textFields(array $metadata): array {
		$fields = [];
		foreach ($metadata as $key => $value) {
			$tag = $this->sanitiseXmlLocalName(name: (string)$key);
			$text = $this->valueText(value: $value);
			if ($tag !== '' && $text !== null) {
				$fields[] = ['tag' => $tag, 'text' => $text];
			}
		}

		return $fields;
	}//end textFields()

	/**
	 * A metadata value as text: lists and objects as JSON.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The text, or null when the value cannot be JSON-encoded.
	 */
	private function valueText(mixed $value): ?string {
		if (is_array($value) === false && is_object($value) === false) {
			return (string)$value;
		}

		$json = json_encode($value);
		if ($json === false) {
			return null;
		}

		return $json;
	}//end valueText()

	/**
	 * Sanitise a metadata key into a valid XML local name (letters,
	 * digits, underscore, hyphen; must not start with a digit).
	 *
	 * @param string $name Raw metadata key.
	 *
	 * @return string Valid XML local name, or '' when nothing usable remains.
	 */
	private function sanitiseXmlLocalName(string $name): string {
		$clean = preg_replace('/[^A-Za-z0-9_-]/', '', $name);
		if ($clean === null || $clean === '') {
			return '';
		}

		if (preg_match('/^[0-9-]/', $clean) === 1) {
			$clean = 'f_' . $clean;
		}

		return $clean;
	}//end sanitiseXmlLocalName()

	/**
	 * Read the max-attachment-bytes tenant config. Defaults to 20 MiB.
	 *
	 * @return int Positive byte cap.
	 */
	private function resolveMaxAttachmentBytes(): int {
		$raw = $this->appConfig->getValueString(
			self::APP_ID,
			self::CFG_MAX_ATTACHMENT_BYTES,
			(string)self::DEFAULT_MAX_ATTACHMENT_BYTES
		);
		$parsed = (int)$raw;
		if ($parsed <= 0) {
			return self::DEFAULT_MAX_ATTACHMENT_BYTES;
		}

		return $parsed;
	}//end resolveMaxAttachmentBytes()
}//end class
