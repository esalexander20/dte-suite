<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\DteDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * DteControllerTest
 *
 * Feature tests for the DTE transmit endpoint.
 * Verifies: POST /api/dte/transmit validates input, signs payload,
 * persists document, and returns JWS + status.
 */
class DteControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A test tenant for the fixture.
     */
    private Tenant $tenant;

    /**
     * A sample DTE payload (Factura de Consumidor Final).
     */
    private array $samplePayload;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Create a test tenant so the 'exists:tenants,id' validator passes.
        $this->tenant = Tenant::create([
            'name'              => 'Test Business SA',
            'nit'               => '12345678-9',
            'nrc'               => '1234567-8',
            'economic_activity' => '4520', // Auto repair
            'municipality_code' => '0101', // San Salvador
            'is_active'         => true,
        ]);

        $this->samplePayload = [
            'identificacion' => [
                'version'          => 1,
                'ambiente'         => '00',
                'tipoDte'          => '01',
                'numeroControl'    => 'DTE-01-00000001-000000000000001',
                'codigoGeneracion' => 'AAAABBBB-CCCC-DDDD-EEEE-FFFFFFFFFFFF',
                'fecEmi'           => '2026-11-26',
                'horEmi'           => '14:30:00',
                'tipoMoneda'       => 'USD',
            ],
            'resumen' => [
                'totalPagar'            => 115.00,
                'montoTotalOperacion'   => 115.00,
                'totalRetencionIMP'     => 0,
                'totalRetencionIva'     => 0,
                'totalRetencion'        => 0,
                'totalIVA'              => 15.00,
            ],
        ];
    }

    // ------------------------------------------------------------------------
    // Tests: B-022 — Wire transmit endpoint end-to-end
    // ------------------------------------------------------------------------

    /**
     * @test
     * POST /api/dte/transmit validates all required fields and returns 201.
     */
    public function test_transmit_validates_required_fields(): void
    {
        $response = $this->postJson('/api/dte/transmit', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'tenant_id',
            'document_type',
            'payload',
            'folio',
            'issued_at',
        ]);
    }

    /**
     * @test
     * POST /api/dte/transmit with valid input returns 201 with JWS and status.
     */
    public function test_transmit_returns_jws_and_status(): void
    {
        // Provide a signing key config so the endpoint can sign.
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../tests/fixtures/dte_private.pem'
        ));

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => $this->tenant->id,
            'document_type' => '01',
            'payload'       => $this->samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'status'      => [],
            'jws'         => [],
            'document_id' => [],
        ]);

        // Response body assertions.
        $json = $response->json();
        $this->assertEquals('signed', $json['status']);
        $this->assertNotEmpty($json['jws']);
        $this->assertGreaterThan(0, $json['document_id']);

        // JWS must be three Base64URL segments separated by dots.
        $segments = explode('.', $json['jws']);
        $this->assertCount(3, $segments);

        // The persisted document must exist and match.
        $document = DteDocument::findOrFail($json['document_id']);
        $this->assertEquals($this->tenant->id, $document->tenant_id);
        $this->assertEquals('01', $document->document_type);
        $this->assertEquals('signed', $document->status);
        $this->assertEquals($json['jws'], $document->jws_signature);
    }

    /**
     * @test
     * POST /api/dte/transmit rejects invalid document_type code.
     */
    public function test_transmit_rejects_invalid_document_type(): void
    {
        Config::set('dte.signing_private_key', '');

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => $this->tenant->id,
            'document_type' => '99', // invalid type
            'payload'       => $this->samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['document_type']);
    }

    /**
     * @test
     * POST /api/dte/transmit rejects unknown tenant_id.
     */
    public function test_transmit_rejects_unknown_tenant(): void
    {
        Config::set('dte.signing_private_key', '');

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => 9999,
            'document_type' => '01',
            'payload'       => $this->samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['tenant_id']);
    }

    /**
     * @test
     * POST /api/dte/{id} returns the persisted document.
     */
    public function test_show_returns_persisted_document(): void
    {
        // Sign and persist a document first.
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../tests/fixtures/dte_private.pem'
        ));

        $transmit = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => $this->tenant->id,
            'document_type' => '01',
            'payload'       => $this->samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ])->json();

        $docId = $transmit['document_id'];

        // GET /api/dte/{id} must return it.
        $response = $this->getJson("/api/dte/{$docId}");
        $response->assertStatus(200);
        $response->assertJsonPath('id', $docId);
        $response->assertJsonPath('status', 'signed');
    }
}
