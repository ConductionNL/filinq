<?php

/**
 * A native SES artifact, read back through the public verifier.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\Signing\AssertionCanonicalizer;
use OCA\Filinq\Service\Signing\NativeSigningProvider;
use OCA\Filinq\Service\SigningVerificationService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The provider signs a document at level SES; SigningVerificationService::verifyDocument()
 * then reads that stored file the way a user's request does.
 */
#[CoversClass(NativeSigningProvider::class)]
#[CoversClass(SigningVerificationService::class)]
#[UsesClass(AssertionCanonicalizer::class)]
class NativeSesRoundTripTest extends TestCase {

	private const SECRET = 'round-trip-secret';

	private const ORIGINAL = "%PDF-1.4\n%besluit 2026-114\n%%EOF\n";

	private const CONTEXT = [
		'signer' => 'Anna de Vries',
		'timestamp' => '2026-10-01T09:30:00+02:00',
		'ip' => '10.0.0.7',
		'level' => 'SES',
	];

	/**
	 * Simple Electronic Signature (SES): the artifact embeds a /DocuDesk-Signature marker that
	 * binds the signer, the timestamp and the IP address with a MAC over the content, and
	 * verifyDocument() reports it valid.
	 *
	 * @return void
	 */
	public function testTheProducedSesArtifactVerifiesWithItsIdentityTimestampAndIp(): void {
		$signed = $this->provider()->produceSignedArtifact(documentContent: self::ORIGINAL, context: self::CONTEXT);

		$this->assertStringContainsString('/DocuDesk-Signature(', $signed);
		$this->assertMatchesRegularExpression('/"mac":"[0-9a-f]{64}"/', $this->markerJson(signed: $signed));

		$result = $this->verify(content: $signed, secret: self::SECRET);

		$this->assertTrue($result['isValid']);
		$this->assertSame('verified', $result['verdict']);
		$this->assertCount(1, $result['signatures']);
		$signature = $result['signatures'][0];
		$this->assertTrue($signature['valid']);
		$this->assertSame('Anna de Vries', $signature['signer']);
		$this->assertSame('2026-10-01T09:30:00+02:00', $signature['timestamp']);
		$this->assertSame('10.0.0.7', $signature['ip']);
		$this->assertSame('SES', $signature['level']);
		$this->assertSame('native', $signature['method']);
	}//end testTheProducedSesArtifactVerifiesWithItsIdentityTimestampAndIp()

	/**
	 * The MAC covers the signer, timestamp and IP: rewriting any of them in the marker fails verification.
	 *
	 * @return void
	 */
	public function testARewrittenIdentityTimestampOrIpNoLongerVerifies(): void {
		$signed = $this->provider()->produceSignedArtifact(documentContent: self::ORIGINAL, context: self::CONTEXT);

		foreach (['signer' => 'Mallory', 'timestamp' => '2026-10-02T09:30:00+02:00', 'ip' => '10.0.0.8'] as $field => $value) {
			$result = $this->verify(content: $this->rewrite(signed: $signed, field: $field, value: $value), secret: self::SECRET);
			$this->assertFalse($result['isValid'], $field . ' is not bound by the MAC');
			$this->assertFalse($result['signatures'][0]['valid'], $field . ' is not bound by the MAC');
		}
	}//end testARewrittenIdentityTimestampOrIpNoLongerVerifies()

	/**
	 * The MAC is over the document content, computed with the server-held secret: a changed
	 * content byte or another secret fails verification.
	 *
	 * @return void
	 */
	public function testTheMacCoversTheContentAndNeedsTheServerSecret(): void {
		$signed = $this->provider()->produceSignedArtifact(documentContent: self::ORIGINAL, context: self::CONTEXT);

		$tampered = str_replace('%besluit 2026-114', '%besluit 2026-115', $signed);
		$this->assertNotSame($signed, $tampered);
		$result = $this->verify(content: $tampered, secret: self::SECRET);
		$this->assertFalse($result['isValid']);
		$this->assertSame('tampered', $result['verdict']);
		$this->assertSame('invalid', $result['signatures'][0]['status']);
		$this->assertSame('mac-mismatch', $result['signatures'][0]['reason']);

		$this->assertFalse($this->verify(content: $signed, secret: 'another-secret')['isValid']);
	}//end testTheMacCoversTheContentAndNeedsTheServerSecret()

	/**
	 * The native provider with the signing secret configured.
	 *
	 * @return NativeSigningProvider The provider.
	 */
	private function provider(): NativeSigningProvider {
		return new NativeSigningProvider(
			logger: $this->createMock(LoggerInterface::class),
			settingsService: $this->createMock(SettingsService::class),
			config: $this->config(secret: self::SECRET)
		);
	}//end provider()

	/**
	 * Verify stored bytes as file 7 in anna's folder.
	 *
	 * @param string $content The stored bytes.
	 * @param string $secret  The verifier's configured secret.
	 *
	 * @return array<string, mixed> The verification result.
	 */
	private function verify(string $content, string $secret): array {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturn($content);
		$file->method('getName')->willReturn('contract-2026-114.pdf');

		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturnCallback(static fn (int $id): array => $id === 7 ? [$file] : []);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);

		$service = new SigningVerificationService(rootFolder: $root, config: $this->config(secret: $secret));
		return $service->verifyDocument(fileId: 7, userId: 'anna');
	}//end verify()

	/**
	 * An app config that answers the signing secret.
	 *
	 * @param string $secret The secret.
	 *
	 * @return IAppConfig The config.
	 */
	private function config(string $secret): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($app === 'filinq' && $key === 'signing_verification_secret') ? $secret : $default
		);
		return $config;
	}//end config()

	/**
	 * The decoded marker JSON.
	 *
	 * @param string $signed The signed bytes.
	 *
	 * @return string The JSON.
	 */
	private function markerJson(string $signed): string {
		$this->assertSame(1, preg_match('/\/DocuDesk-Signature\(([A-Za-z0-9+\/=]+)\)/', $signed, $match));
		return (string)base64_decode($match[1]);
	}//end markerJson()

	/**
	 * The signed bytes with one assertion field rewritten, the MAC kept.
	 *
	 * @param string $signed The signed bytes.
	 * @param string $field  The field.
	 * @param string $value  The new value.
	 *
	 * @return string The rewritten bytes.
	 */
	private function rewrite(string $signed, string $field, string $value): string {
		$assertion = json_decode($this->markerJson(signed: $signed), true);
		$assertion[$field] = $value;
		$encoded = base64_encode((string)json_encode($assertion));
		return (string)preg_replace('/\/DocuDesk-Signature\([A-Za-z0-9+\/=]+\)/', '/DocuDesk-Signature(' . $encoded . ')', $signed);
	}//end rewrite()
}//end class
