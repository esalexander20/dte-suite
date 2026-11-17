<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create the dte_documents table.
 *
 * Stores every DTE (Documento Tributario Electrónico) document record,
 * including its full JSON payload, the JWS RS512 signature, the Ministerio de
 * Hacienda response data, and the current lifecycle status.
 *
 * Document type codes (MH catalogue):
 *   01 = Factura de Consumidor Final
 *   03 = Crédito Fiscal
 *   05 = Nota de Crédito
 *   06 = Nota de Débito
 *   11 = Factura de Exportación
 *
 * Status lifecycle:
 *   draft → signed → transmitted → accepted | rejected
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dte_documents', function (Blueprint $table): void {
            // Primary key
            $table->id();

            // Multi-tenant FK — cascade deletes propagate when a tenant is removed.
            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            // MH DTE document type code (see catalogue above).
            $table->enum('document_type', ['01', '03', '05', '06', '11']);

            // Sequential correlativo / folio assigned by the issuing system.
            $table->string('folio', 20);

            // Complete DTE JSON payload as transmitted to / received from MH.
            $table->json('json_payload');

            // JWS RS512 compact serialization (header.payload.signature).
            // TEXT because compact JWS tokens for DTE can exceed 4 KB.
            $table->text('jws_signature');

            // Ministerio de Hacienda API response code (codigoGeneracion or error).
            // Nullable until the document has been transmitted.
            $table->string('mh_response_code', 50)->nullable();

            // MH sello de recibido — the reception stamp string returned by MH
            // upon successful acceptance. Nullable until accepted.
            $table->text('mh_sello_recibido')->nullable();

            // Document lifecycle status.
            $table->enum('status', ['draft', 'signed', 'transmitted', 'accepted', 'rejected'])
                ->default('draft');

            // Business datetime when the document was legally issued.
            $table->dateTime('issued_at');

            // Datetime when the signed document was actually sent to MH.
            $table->dateTime('transmitted_at')->nullable();

            $table->timestamps();

            // Composite index: common query pattern — all documents for a tenant
            // filtered by status and type.
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'document_type']);

            // Unique folio per tenant per document type.
            $table->unique(['tenant_id', 'document_type', 'folio'], 'dte_folio_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dte_documents');
    }
};
