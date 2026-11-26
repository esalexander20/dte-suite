<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\DteSigningService;
use PHPUnit\Framework\TestCase;

/**
 * DteSigningServiceTest
 *
 * Unit tests for DteSigningService — JWS RS512 signing and verification logic.
 *
 * -------------------------------------------------------------------------
 * NOTE: These tests require a real RSA keypair to execute.
 * -------------------------------------------------------------------------
 * Before running, generate a 2048-bit (minimum) or 4096-bit RSA keypair:
 *
 *   openssl genrsa -out tests/fixtures/dte_private.pem 4096
 *   openssl rsa -in tests/fixtures/dte_private.pem \
 *               -pubout -out tests/fixtures/dte_public.pem
 *
 * The tests read the keypair from the class constants PRIVATE_KEY_PEM and
 * PUBLIC_KEY_PEM — replace the placeholder strings below with the PEM content,
 * OR load them from environment variables / temp files in a real CI pipeline.
 * -------------------------------------------------------------------------
 *
 * @package Tests\Unit
 */
class DteSigningServiceTest extends TestCase
{
    // -------------------------------------------------------------------------
    // RSA keypair placeholders — replace with real PEM strings to run tests.
    // In CI, inject via SIGNING_TEST_PRIVATE_KEY / SIGNING_TEST_PUBLIC_KEY env.
    // -------------------------------------------------------------------------

    /**
     * Keys are loaded at runtime from tests/fixtures/ (gitignored) or the
     * SIGNING_TEST_PRIVATE_KEY / SIGNING_TEST_PUBLIC_KEY env variables.
     * Generate the fixture keypair with:
     *
     *   openssl genrsa -out tests/fixtures/dte_private.pem 4096
     *   openssl rsa -in tests/fixtures/dte_private.pem \
     *               -pubout -out tests/fixtures/dte_public.pem
     */
    private const PRIVATE_KEY_FIXTURE = __DIR__ . '/../fixtures/dte_private.pem';
    private const PUBLIC_KEY_FIXTURE  = __DIR__ . '/../fixtures/dte_public.pem';

    private const PRIVATE_KEY_PEM = '-----BEGIN RSA PRIVATE KEY-----
REPLACE_WITH_REAL_RSA_PRIVATE_KEY_PEM_CONTENT
-----END RSA PRIVATE KEY-----';

    private const PUBLIC_KEY_PEM = '-----BEGIN PUBLIC KEY-----
REPLACE_WITH_REAL_RSA_PUBLIC_KEY_PEM_CONTENT
-----END PUBLIC KEY-----';

    private DteSigningService $service;

    /** Sample DTE payload used across tests. */
    private array $sampleDocument;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new DteSigningService();

        $this->sampleDocument = [
            'identificacion' => [
                'version'          => 1,
                'ambiente'         => '00',   // 00 = test, 01 = production
                'tipoDte'          => '01',
                'numeroControl'    => 'DTE-01-00000001-000000000000001',
                'codigoGeneracion' => 'AAAABBBB-CCCC-DDDD-EEEE-FFFFFFFFFFFF',
                'fecEmi'           => '2026-11-16',
                'horEmi'           => '10:00:00',
                'tipoMoneda'       => 'USD',
            ],
            'resumen' => [
                'totalPagar' => 115.00,
                'montoTotalOperacion' => 115.00,
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Test: signDocument returns a non-empty compact JWS string
    // -------------------------------------------------------------------------

    /**
     * @test
     * signDocument() must return a non-empty string in JWS compact serialization
     * format (three Base64URL segments separated by dots).
     */
    public function test_sign_document_returns_non_empty_jws_string(): void
    {
        $privateKey = $this->resolvePrivateKey();
        $this->skipIfPlaceholderKey($privateKey, 'private');

        $jws = $this->service->signDocument($this->sampleDocument, $privateKey);

        // Must be a non-empty string.
        $this->assertNotEmpty($jws, 'signDocument() should return a non-empty JWS string');

        // Must be a valid compact JWS: exactly three segments separated by dots.
        $segments = explode('.', $jws);
        $this->assertCount(
            3,
            $segments,
            'JWS compact serialization must contain exactly 3 Base64URL segments'
        );

        // Each segment must be non-empty.
        foreach ($segments as $i => $segment) {
            $this->assertNotEmpty($segment, "JWS segment [{$i}] must not be empty");
        }
    }

    // -------------------------------------------------------------------------
    // Test: verifyDocument returns true for a valid signature
    // -------------------------------------------------------------------------

    /**
     * @test
     * verifyDocument() must return true when the JWS was signed with the
     * private key corresponding to the provided public key.
     */
    public function test_verify_document_returns_true_for_valid_signature(): void
    {
        $privateKey = $this->resolvePrivateKey();
        $publicKey  = $this->resolvePublicKey();
        $this->skipIfPlaceholderKey($privateKey, 'private');
        $this->skipIfPlaceholderKey($publicKey, 'public');

        $jws = $this->service->signDocument($this->sampleDocument, $privateKey);

        $isValid = $this->service->verifyDocument($jws, $publicKey);

        $this->assertTrue(
            $isValid,
            'verifyDocument() should return true for a JWS signed with the matching private key'
        );
    }

    // -------------------------------------------------------------------------
    // Test: verifyDocument returns false for a tampered document
    // -------------------------------------------------------------------------

    /**
     * @test
     * verifyDocument() must return false when the JWS payload segment has been
     * tampered with after signing (i.e. the signature no longer matches).
     */
    public function test_verify_document_returns_false_for_tampered_jws(): void
    {
        $privateKey = $this->resolvePrivateKey();
        $publicKey  = $this->resolvePublicKey();
        $this->skipIfPlaceholderKey($privateKey, 'private');
        $this->skipIfPlaceholderKey($publicKey, 'public');

        $jws = $this->service->signDocument($this->sampleDocument, $privateKey);

        // Tamper: replace the payload segment with a different Base64URL value.
        $segments = explode('.', $jws);
        $tamperedPayload = rtrim(
            strtr(base64_encode(json_encode(['tampered' => true])), '+/', '-_'),
            '='
        );
        $segments[1]  = $tamperedPayload;
        $tamperedJws  = implode('.', $segments);

        $isValid = $this->service->verifyDocument($tamperedJws, $publicKey);

        $this->assertFalse(
            $isValid,
            'verifyDocument() should return false when the JWS payload has been tampered with'
        );
    }

    // -------------------------------------------------------------------------
    // Test: signDocument throws on empty private key
    // -------------------------------------------------------------------------

    /**
     * @test
     * signDocument() must throw InvalidArgumentException when given an empty
     * private key string.
     */
    public function test_sign_document_throws_on_empty_private_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->service->signDocument($this->sampleDocument, '');
    }

    // -------------------------------------------------------------------------
    // Test: verifyDocument throws on malformed JWS
    // -------------------------------------------------------------------------

    /**
     * @test
     * verifyDocument() must throw InvalidArgumentException for a string that is
     * not a valid three-segment JWS compact serialization.
     */
    public function test_verify_document_throws_on_malformed_jws(): void
    {
        $publicKey = $this->resolvePublicKey();
        $this->skipIfPlaceholderKey($publicKey, 'public');

        $this->expectException(\InvalidArgumentException::class);

        $this->service->verifyDocument('not.a.valid.jws.token', $publicKey);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Load the private key: env variable → tests/fixtures/dte_private.pem →
     * class constant placeholder (causes skip).
     */
    private function resolvePrivateKey(): string
    {
        if ($env = getenv('SIGNING_TEST_PRIVATE_KEY')) {
            return $env;
        }

        return $this->loadFixtureKey(self::PRIVATE_KEY_FIXTURE) ?? self::PRIVATE_KEY_PEM;
    }

    /**
     * Load the public key: env variable → tests/fixtures/dte_public.pem →
     * class constant placeholder (causes skip).
     */
    private function resolvePublicKey(): string
    {
        if ($env = getenv('SIGNING_TEST_PUBLIC_KEY')) {
            return $env;
        }

        return $this->loadFixtureKey(self::PUBLIC_KEY_FIXTURE) ?? self::PUBLIC_KEY_PEM;
    }

    /**
     * Read a PEM key from a fixture file, or null if the file does not exist.
     */
    private function loadFixtureKey(string $path): ?string
    {
        if (is_file($path) && filesize($path) > 0) {
            $contents = file_get_contents($path);

            return $contents === false ? null : trim($contents);
        }

        return null;
    }

    /**
     * Skip a test if the key is still the placeholder string.
     *
     * @param string $key  Key PEM content to check.
     * @param string $type 'private' | 'public' (for the skip message).
     */
    private function skipIfPlaceholderKey(string $key, string $type): void
    {
        if (str_contains($key, 'REPLACE_WITH_REAL_RSA')) {
            $this->markTestSkipped(
                "Skipping: replace the {$type} key placeholder in " . self::class .
                " or set the SIGNING_TEST_" . strtoupper($type) . "_KEY env variable."
            );
        }
    }
}
