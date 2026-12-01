<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DteDocument;
use Httpful\Request;
use Illuminate\Support\Facades\Log;

/**
 * MHTransmissionService
 *
 * Handles all communication with the Ministerio de Hacienda DTE API:
 *  1. Authenticates (POST /seguridad/auth) → caches JWT for 24h (prod) / 48h (test)
 *  2. Transmits a signed DTE (POST /fesv/recepciondte) → parses selloRecibido / rejection
 *
 * Uses nategood/httpful for HTTP calls. All responses are parsed and mapped to
 * our DteDocument status lifecycle: signed → transmitted → accepted | rejected.
 *
 * @see https://apitest.dtes.mh.gob.sv / https://api.dtes.mh.gob.sv
 */
class MHTransmissionService
{
    private ?string $jwtToken = null;
    private float   $tokenExpiry;

    // ------------------------------------------------------------------------
    // Auth
    // ------------------------------------------------------------------------

    /**
     * Get a cached Bearer token, refreshing only when expired.
     */
    public function getToken(): string
    {
        if ($this->jwtToken !== null && time() < $this->tokenExpiry) {
            return $this->jwtToken;
        }

        $this->jwtToken = $this->authenticate();
        // 48h for test env, 24h for production
        $ttl = config('dte.environment') === 'production' ? 86400 : 172800;
        $this->tokenExpiry = time() + $ttl;

        return $this->jwtToken;
    }

    /**
     * POST /seguridad/auth with form-encoded credentials.
     *
     * Response shape: { "status": "OK", "body": { "token": "Bearer <jwt>", ... } }
     */
    private function authenticate(): string
    {
        $url   = rtrim(config('dte.api_url'), '/') . '/seguridad/auth';
        $user  = config('dte.api_user', '');
        $pass  = config('dte.api_password', '');

        if ($user === '' || $pass === '') {
            Log::warning('MH transmission attempted without credentials — skipping', [
                'environment' => config('dte.environment'),
            ]);

            return '';
        }

        try {
            $response = Request::post($url)
                ->addHeader('Content-Type', 'application/x-www-form-urlencoded')
                ->addHeader('User-Agent', 'garappge/dte-suite/1.0')
                ->body(['user' => $user, 'pwd' => $pass])
                ->send();

            $body = $response->body;

            if (($body->status ?? null) !== 'OK') {
                Log::error('MH authentication failed', [
                    'status'    => $body->status ?? null,
                    'url'       => $url,
                ]);

                return '';
            }

            $token = $body->body->token ?? '';

            if ($token === '') {
                Log::error('MH auth response contained no token', ['response' => json_encode($body)]);
            }

            return $token;
        } catch (\Exception $e) {
            Log::error('MH auth exception', [
                'error'   => $e->getMessage(),
                'url'     => $url,
            ]);

            return '';
        }
    }

    // ------------------------------------------------------------------------
    // Transmission
    // ------------------------------------------------------------------------

    /**
     * Transmit a single DTE to MH via /fesv/recepciondte (synchronous).
     *
     * The DTE is sent as a JSON "sobre de recepción" containing the JWS compact
     * serialization. The MH response includes estado, selloRecibido, codigoMsg,
     * and descripcionMsg which are mapped back to the DteDocument record.
     *
     * @param  \App\Models\DteDocument $document   Already-signed document.
     * @param  string                  $jws        Compact JWS (header.payload.signature).
     * @return array{accepted: bool, mh_response_code: string|null, mh_sello_recibido: string|null, status: string}
     */
    public function transmitDocument(DteDocument $document, string $jws): array
    {
        $token = $this->getToken();

        if ($token === '') {
            return [
                'accepted'            => false,
                'mh_response_code'    => null,
                'mh_sello_recibido'   => null,
                'status'              => 'signed', // remain at signed — auth failure, retry safe
            ];
        }

        $url   = rtrim(config('dte.api_url'), '/') . '/fesv/recepciondte';
        $dteId = $document->id;

        // Build the "sobre de recepción" envelope expected by MH.
        // Structure: { "ambiente": "00", "idEnvio": <local_id>, "version": 1,
        //              "tipoDte": "01", "documento": "<jws>" }
        $identificacion = $document->json_payload['identificacion'] ?? [];
        $tipoDte        = $document->document_type;
        $ambiente       = config('dte.environment') === 'production' ? '01' : '00';

        $envelope = [
            'ambiente'  => $ambiente,
            'idEnvio'   => $dteId,
            'version'   => 1,
            'tipoDte'   => $tipoDte,
            'documento' => $jws,
        ];

        try {
            $response = Request::post($url)
                ->addHeader('Content-Type', 'application/json')
                ->addHeader('Authorization', 'Bearer ' . $token)
                ->body($envelope, 'json')
                ->send();

            $body = $response->body;

            $estado       = $body->estado ?? '';
            $codigoMsg    = $body->codigoMsg ?? null;
            $descripcion  = $body->descripcionMsg ?? '';
            $selloRecibido = $body->selloRecibido ?? null;

            $accepted = ($estado === 'PROCESADO') || ($codigoMsg === '001');

            if ($accepted) {
                Log::info('MH reception accepted', [
                    'document_id' => $dteId,
                    'sello'       => $selloRecibido,
                    'codigoMsg'   => $codigoMsg,
                ]);
            } else {
                Log::warning('MH reception rejected', [
                    'document_id'   => $dteId,
                    'estado'        => $estado,
                    'codigoMsg'     => $codigoMsg,
                    'descripcionMsg' => $descripcion,
                ]);
            }

            return [
                'accepted'            => $accepted,
                'mh_response_code'    => $codigoMsg,
                'mh_sello_recibido'   => $selloRecibido,
                'status'              => $accepted ? 'accepted' : 'rejected',
            ];
        } catch (\Exception $e) {
            Log::error('MH transmission exception', [
                'error'     => $e->getMessage(),
                'document'  => $dteId,
                'url'       => $url,
            ]);

            return [
                'accepted'            => false,
                'mh_response_code'    => null,
                'mh_sello_recibido'   => null,
                'status'              => 'signed', // unchanged — safe to retry
            ];
        }
    }
}
