<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DteDocument;
use App\Models\Tenant;
use App\Services\DteSigningService;
use App\Services\MHTransmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * DteController
 *
 * Handles HTTP endpoints for DTE (Documento Tributario Electrónico) operations:
 * signing, transmitting to Ministerio de Hacienda, and retrieving documents.
 *
 * Routes handled:
 *   POST /api/dte/transmit  → transmit()
 *   GET  /api/dte/{id}      → show()
 *
 * @package App\Http\Controllers
 */
class DteController extends Controller
{
    /**
     * @param DteSigningService $signingService Injected JWS signing service.
     */
    public function __construct(
        private readonly DteSigningService $signingService,
        private readonly MHTransmissionService $transmissionService
    ) {}

    // -------------------------------------------------------------------------
    // POST /api/dte/transmit
    // -------------------------------------------------------------------------

    /**
     * Validate, sign, persist and (stub) transmit a DTE document.
     *
     * Expected JSON body:
     * ```json
     * {
     *   "tenant_id":      1,
     *   "document_type":  "01",
     *   "payload":        { ...DTE fields... },
     *   "folio":          "000000001",
     *   "issued_at":      "2026-11-16T10:00:00"
     * }
     * ```
     *
     * Response (201 Created):
     * ```json
     * {
     *   "status":  "signed",
     *   "jws":     "<compact JWS serialization>",
     *   "document_id": 42
     * }
     * ```
     *
     * @param  Request      $request Incoming HTTP request.
     * @return JsonResponse          JSON response with JWS and status.
     */
    public function transmit(Request $request): JsonResponse
    {
        // --- Validation -------------------------------------------------------
        $validated = $request->validate([
            'tenant_id'     => ['required', 'integer', 'exists:tenants,id'],
            'document_type' => ['required', 'string', Rule::in(array_keys(DteDocument::DOCUMENT_TYPES))],
            'payload'       => ['required', 'array'],
            'folio'         => ['required', 'string', 'max:20'],
            'issued_at'     => ['required', 'date'],
        ]);

        // --- Load tenant & private key ----------------------------------------
        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail($validated['tenant_id']);

        // NOTE (B-020): The private key will be fetched from the tenant's
        // key vault record. For the MVP skeleton this is a placeholder — the
        // actual key management (HSM / Laravel Vault) is tracked in B-022.
        $privateKey = config('dte.signing_private_key', '');

        // --- Sign the document ------------------------------------------------
        $jws = $this->signingService->signDocument(
            $validated['payload'],
            $privateKey
        );

        // --- Persist ----------------------------------------------------------
        $document = DB::transaction(function () use ($validated, $jws, $tenant): DteDocument {
            return DteDocument::create([
                'tenant_id'     => $tenant->id,
                'document_type' => $validated['document_type'],
                'folio'         => $validated['folio'],
                'json_payload'  => $validated['payload'],
                'jws_signature' => $jws,
                'status'        => 'signed',
                'issued_at'     => $validated['issued_at'],
            ]);
        });

        // --- Transmit to MH ---------------------------------------------------
        $transmissionResult = $this->transmissionService->transmitDocument(
            $document,
            $jws
        );

        // Update document status from MH response
        $document->update([
            'status'              => $transmissionResult['status'],
            'mh_response_code'    => $transmissionResult['mh_response_code'],
            'mh_sello_recibido'   => $transmissionResult['mh_sello_recibido'],
            'transmitted_at'      => now(),
        ]);

        return response()->json([
            'status'      => $transmissionResult['status'],
            'jws'         => $jws,
            'document_id' => $document->id,
            'mh_response_code' => $transmissionResult['mh_response_code'],
            'mh_sello_recibido' => $transmissionResult['mh_sello_recibido'],
            'accepted'    => $transmissionResult['accepted'],
        ], 201);
    }

    // -------------------------------------------------------------------------
    // GET /api/dte/{id}
    // -------------------------------------------------------------------------

    /**
     * Retrieve a DTE document by its primary key.
     *
     * Response (200 OK):
     * ```json
     * {
     *   "id":                 42,
     *   "tenant_id":          1,
     *   "document_type":      "01",
     *   "folio":              "000000001",
     *   "status":             "signed",
     *   "mh_response_code":   null,
     *   "mh_sello_recibido":  null,
     *   "issued_at":          "2026-11-16T10:00:00.000000Z",
     *   "transmitted_at":     null
     * }
     * ```
     *
     * @param  Request      $request Incoming HTTP request.
     * @param  int          $id      Primary key of the DTE document.
     * @return JsonResponse          JSON representation of the document.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $document = DteDocument::with('tenant')->findOrFail($id);

        return response()->json($document);
    }
}
