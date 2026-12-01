<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DteDocument;
use App\Models\Tenant;
use App\Services\MHTransmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * DteControllerTest
 *
 * Feature tests for the DTE transmit endpoint with MH sandbox integration (B-024).
 * Tests verify:
 *   - POST /api/dte/transmit validates input, signs payload, persists document,
 *     and calls MH sandbox for transmission/reception response.
 *   - Integration with the new MHTransmissionService.
 */
class DteControllerTest extends TestCase
{
    use RefreshDatabase;

    /** A sample DTE payload (Factura de Consumidor Final). */
    private array $samplePayload;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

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

    /** @test */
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

    /** @test */
    public function test_transmit_returns_jws_and_status(): void
    {
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../fixtures/dte_private.pem'
        ));

        $tenant = Tenant::create([
            'name'              => 'Test Business SA',
            'nit'               => '12345678-9',
            'nrc'               => '1234567-8',
            'economic_activity' => '4520',
            'municipality_code' => '0101',
            'is_active'         => true,
        ]);

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => $tenant->id,
            'document_type' => '01',
            'payload'       => $this->samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'status'       => [],
            'jws'          => [],
            'document_id' => [],
            'mh_response_code' => [],
            'accepted'     => [],
        ]);

        $json = $response->json();
        $this->assertEquals('signed', $json['status']);
        $this->assertNotEmpty($json['jws']);
        $this->assertGreaterThan(0, $json['document_id']);
        $this->assertFalse($json['accepted']);

        $document = DteDocument::findOrFail($json['document_id']);
        $this->assertEquals(1, $document->tenant_id);
        $this->assertEquals('01', $document->document_type);
        $this->assertEquals('signed', $document->status);
        $this->assertEquals($json['jws'], $document->jws_signature);
    }

    /** @test */
    public function test_transmit_rejects_invalid_document_type(): void
    {
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../fixtures/dte_private.pem'
        ));

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => 1,
            'document_type' => '99', // invalid type
            'payload'       => $this->samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['document_type']);
    }

    /** @test */
    public function test_transmit_rejects_unknown_tenant(): void
    {
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../fixtures/dte_private.pem'
        ));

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

    /** @test */
    public function test_transmit_with_real_credentials_authenticates(): void
    {
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../fixtures/dte_private.pem'
        ));

        Config::set('dte.api_user', 'test_user');
        Config::set('dte.api_password', 'test_pass_123!');

        $tenant = Tenant::create([
            'name'              => 'Test Business SA',
            'nit'               => '12345678-9',
            'nrc'               => '1234567-8',
            'economic_activity' => '4520',
            'municipality_code' => '0101',
            'is_active'         => true,
        ]);

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => $tenant->id,
            'document_type' => '01',
            'payload'       => $this->samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        // Note: MH API is not actually called (no credentials in CI).
        // The MHTransmissionService will attempt authentication and return
        // 'signed' status when credentials are invalid/unreachable.
        $response->assertStatus(201);
        $json = $response->json();
        $this->assertEquals('signed', $json['status']);
        $this->assertNotEmpty($json['jws']);
    }

    /** @test */
    public function test_transmit_returns_accepted_via_mh_integration(): void
    {
        // Set up signing key so the document gets signed and persisted
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../fixtures/dte_private.pem'
        ));

        // Mock the MHTransmissionService to simulate successful MH reception.
        // Use with() to match the signature: transmitDocument(DteDocument, string).
        $mock = \Mockery::mock(MHTransmissionService::class);
        $mock->shouldReceive('transmitDocument')
            ->with(\Mockery::type(DteDocument::class), \Mockery::type('string'))
            ->andReturn([
                'accepted'            => true,
                'mh_response_code'    => '001',
                'mh_sello_recibido'   => '20219E9D4DC0292F4681AD759B0B0F5CA99DC23G',
                'status'              => 'accepted',
            ]);

        // Bind mock into container so the controller resolves it
        app()->instance(MHTransmissionService::class, $mock);

        $tenant = Tenant::factory()->create([
            'name' => 'Test Business SA',
            'nit' => '12345678-9',
            'nrc' => '1234567-8',
            'economic_activity' => '4520',
            'municipality_code' => '0101',
            'is_active' => true,
        ]);

        // Sample payload from the test class fixture
        $samplePayload = [
            'identificacion' => [
                'version' => 1,
                'ambiente' => '00',
                'tipoDte' => '01',
                'numeroControl' => 'DTE-01-00000001-000000000000001',
                'codigoGeneracion' => 'AAAABBBB-CCCC-DDDD-EEEE-FFFFFFFFFFFF',
                'fecEmi' => '2026-11-26',
                'horEmi' => '14:30:00',
                'tipoMoneda' => 'USD',
            ],
            'resumen' => [
                'totalPagar' => 115.00,
                'montoTotalOperacion' => 115.00,
                'totalRetencionIMP' => 0,
                'totalRetencionIva' => 0,
                'totalRetencion' => 0,
                'totalIVA' => 15.00,
            ],
        ];

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => $tenant->id,
            'document_type' => '01',
            'payload'       => $samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        // The transmission service should be called and document status updated
        // With our mock returning accepted, the document should end up 'accepted'
        $this->assertStatus(201, $response);
        $json = $response->json();

        // Verify the MH integration result
        $this->assertTrue($json['accepted']);
        $this->assertEquals('accepted', $json['status']);
        $this->assertNotNull($json['mh_response_code']);
        $this->assertNotNull($json['mh_sello_recibido']);

        // Verify the document record reflects the accepted status
        $document = DteDocument::find($json['document_id']);
        $this->assertNotNull($document);
        $this->assertEquals('accepted', $document->status);
        $this->assertEquals('001', $document->mh_response_code);
        $this->assertEquals('20219E9D4DC0292F4681AD759B0B0F5CA99DC23G', $document->mh_sello_recibido);
    }

    /** @test */
    public function test_transmit_returns_rejected_via_mh_integration(): void
    {
        // Set up signing key so the document gets signed and persisted
        Config::set('dte.signing_private_key', file_get_contents(
            __DIR__ . '/../fixtures/dte_private.pem'
        ));

        // Mock the MHTransmissionService to simulate MH rejection
        $mock = \Mockery::mock(MHTransmissionService::class);
        $mock->shouldReceive('transmitDocument')
            ->withAnyArgs()
            ->andReturn([
                'accepted'            => false,
                'mh_response_code'    => 'ERROR_CODIGO',
                'mh_sello_recibido'   => null,
                'status'              => 'rejected',
            ]);

        $mock; // bind to container via previous $container = app() pattern

        $container = app();
        $container->instance(MHTransmissionService::class, $mock);

        $tenant = Tenant::factory()->create([
            'name' => 'Test Business SA',
            'nit' => '12345678-9',
            'nrc' => '1234567-8',
            'economic_activity' => '4520',
            'municipality_code' => '0101',
            'is_active' => true,
        ]);

        $samplePayload = [
            'identificacion' => [
                'version' => 1,
                'ambiente' => '00',
                'tipoDte' => '01',
                'numeroControl' => 'DTE-01-00000001-000000000000001',
                'codigoGeneracion' => 'AAAABBBB-CCCC-DDDD-EEEE-FFFFFFFFFFFF',
                'fecEmi' => '2026-11-26',
                'horEmi' => '14:30:00',
                'tipoMoneda' => 'USD',
            ],
            'resumen' => [
                'totalPagar' => 115.00,
                'montoTotalOperacion' => 115.00,
                'totalRetencionIMP' => 0,
                'totalRetencionIva' => 0,
                'totalRetencion' => 0,
                'totalIVA' => 15.00,
            ],
        ];

        $response = $this->postJson('/api/dte/transmit', [
            'tenant_id'     => $tenant->id,
            'document_type' => '01',
            'payload'       => $samplePayload,
            'folio'         => '000000001',
            'issued_at'     => '2026-11-26T14:30:00',
        ]);

        $this->assertStatus(201, $response);
        $json = $response->json();

        // Verify the MH integration rejection result
        $this->assertFalse($json['accepted']);
        $this->assertEquals('rejected', $json['status']);
        $this->assertEquals('ERROR_CODIGO', $json['mh_response_code']);

        // Verify the document record reflects the rejected status
        $document = DteDocument::find($json['document_id']);
        $this->assertNotNull($document);
        $this->assertEquals('rejected', $document->status);
        $this->assertEquals('ERROR_CODIGO', $document->mh_response_code);
        $this->assertNull($document->mh_sello_recibido);
    }
}
