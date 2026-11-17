<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * DteSigningService
 *
 * Handles cryptographic signing and verification of DTE (Documento Tributario
 * Electrónico) JSON documents using JWS compact serialization with the RS512
 * algorithm (RSA + SHA-512), as required by the El Salvador Ministerio de
 * Hacienda DTE specification.
 *
 * JWS Compact Serialization format:
 *   BASE64URL(header) . BASE64URL(payload) . BASE64URL(signature)
 *
 * @package App\Services
 * @see     https://www.rfc-editor.org/rfc/rfc7515  JSON Web Signature (JWS)
 * @see     https://www.rfc-editor.org/rfc/rfc7518  JSON Web Algorithms (JWA)
 */
class DteSigningService
{
    /**
     * JWS JOSE Header for RS512.
     *
     * @var array<string, string>
     */
    private const JWS_HEADER = [
        'alg' => 'RS512',
        'typ' => 'JWT',
    ];

    /**
     * Sign a DTE JSON document and return the JWS compact serialization.
     *
     * The document array is JSON-encoded as the JWS payload. The signing input
     * is BASE64URL(header) . "." . BASE64URL(payload), signed with the RSA
     * private key using SHA-512 (OPENSSL_ALGO_SHA512). The resulting compact
     * serialization is:
     *
     *   BASE64URL(header) . "." . BASE64URL(payload) . "." . BASE64URL(sig)
     *
     * @param  array<string, mixed> $document   The DTE document as a PHP array
     *                                          (will be JSON-encoded as payload).
     * @param  string               $privateKey PEM-encoded RSA private key.
     *
     * @return string JWS compact serialization (three Base64URL segments
     *                joined by dots).
     *
     * @throws InvalidArgumentException If the private key is empty or invalid.
     * @throws RuntimeException         If OpenSSL signing fails.
     */
    public function signDocument(array $document, string $privateKey): string
    {
        if (empty($privateKey)) {
            throw new InvalidArgumentException('Private key must not be empty.');
        }

        // Load the private key resource; openssl_pkey_get_private returns
        // OpenSSLAsymmetricKey on PHP 8+ or false on failure.
        $keyResource = openssl_pkey_get_private($privateKey);
        if ($keyResource === false) {
            throw new InvalidArgumentException(
                'Invalid PEM private key: ' . openssl_error_string()
            );
        }

        // Build the JWS signing input: BASE64URL(header).BASE64URL(payload)
        $headerSegment  = $this->base64UrlEncode(json_encode(self::JWS_HEADER, JSON_THROW_ON_ERROR));
        $payloadSegment = $this->base64UrlEncode(json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $signingInput   = $headerSegment . '.' . $payloadSegment;

        // Sign with RSA-SHA512 via OpenSSL.
        $signature = '';
        $success   = openssl_sign($signingInput, $signature, $keyResource, OPENSSL_ALGO_SHA512);

        if (! $success) {
            throw new RuntimeException(
                'openssl_sign failed: ' . openssl_error_string()
            );
        }

        $signatureSegment = $this->base64UrlEncode($signature);

        return $signingInput . '.' . $signatureSegment;
    }

    /**
     * Verify a JWS compact serialization against a PEM RSA public key.
     *
     * Splits the token into its three segments, reconstructs the signing input
     * (header.payload), decodes the signature, and verifies it using
     * openssl_verify with OPENSSL_ALGO_SHA512.
     *
     * @param  string $jws       JWS compact serialization to verify.
     * @param  string $publicKey PEM-encoded RSA public key.
     *
     * @return bool True if the signature is valid, false otherwise.
     *
     * @throws InvalidArgumentException If the JWS format is invalid or the
     *                                  public key cannot be loaded.
     */
    public function verifyDocument(string $jws, string $publicKey): bool
    {
        if (empty($publicKey)) {
            throw new InvalidArgumentException('Public key must not be empty.');
        }

        $parts = explode('.', $jws);
        if (count($parts) !== 3) {
            throw new InvalidArgumentException(
                'Invalid JWS compact serialization: expected exactly 3 segments.'
            );
        }

        [$headerSegment, $payloadSegment, $signatureSegment] = $parts;

        $signingInput = $headerSegment . '.' . $payloadSegment;
        $signature    = $this->base64UrlDecode($signatureSegment);

        $keyResource = openssl_pkey_get_public($publicKey);
        if ($keyResource === false) {
            throw new InvalidArgumentException(
                'Invalid PEM public key: ' . openssl_error_string()
            );
        }

        $result = openssl_verify($signingInput, $signature, $keyResource, OPENSSL_ALGO_SHA512);

        // openssl_verify returns 1 (valid), 0 (invalid), or -1 (error).
        return $result === 1;
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Encode data as Base64URL (RFC 4648 §5), without padding.
     *
     * @param  string $data Raw binary or UTF-8 string to encode.
     * @return string Base64URL-encoded string.
     */
    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Decode a Base64URL-encoded string (RFC 4648 §5).
     *
     * @param  string $data Base64URL-encoded input (padding optional).
     * @return string Decoded raw binary string.
     */
    private function base64UrlDecode(string $data): string
    {
        // Re-add padding if needed.
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true) ?: '';
    }
}
