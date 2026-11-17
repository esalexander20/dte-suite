<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DteDocument
 *
 * Represents a single DTE (Documento Tributario Electrónico) record in the
 * system. Tracks the full lifecycle from draft creation through JWS signing
 * to Ministerio de Hacienda transmission and final acceptance or rejection.
 *
 * Document type codes follow the MH catalogue:
 *   01 = Factura de Consumidor Final
 *   03 = Crédito Fiscal
 *   05 = Nota de Crédito
 *   06 = Nota de Débito
 *   11 = Factura de Exportación
 *
 * Status lifecycle: draft → signed → transmitted → accepted | rejected
 *
 * @property int         $id
 * @property int         $tenant_id           Owning tenant (foreign key)
 * @property string      $document_type       MH document type code (01,03,05,06,11)
 * @property string      $folio               Sequential document number (correlativo)
 * @property array       $json_payload        Full DTE JSON payload (cast to array)
 * @property string      $jws_signature       JWS RS512 compact serialization
 * @property string|null $mh_response_code    MH API response code after transmission
 * @property string|null $mh_sello_recibido   MH reception stamp (sello de recibido)
 * @property string      $status              Current lifecycle status
 * @property string      $issued_at           Document issue datetime
 * @property string|null $transmitted_at      Datetime when transmitted to MH
 *
 * @package App\Models
 */
class DteDocument extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'dte_documents';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'tenant_id',
        'document_type',
        'folio',
        'json_payload',
        'jws_signature',
        'mh_response_code',
        'mh_sello_recibido',
        'status',
        'issued_at',
        'transmitted_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'json_payload'   => 'array',
        'issued_at'      => 'datetime',
        'transmitted_at' => 'datetime',
    ];

    /**
     * Valid DTE document type codes per MH catalogue.
     *
     * @var array<string, string>
     */
    public const DOCUMENT_TYPES = [
        '01' => 'Factura de Consumidor Final',
        '03' => 'Crédito Fiscal',
        '05' => 'Nota de Crédito',
        '06' => 'Nota de Débito',
        '11' => 'Factura de Exportación',
    ];

    /**
     * Valid document lifecycle status values.
     *
     * @var array<int, string>
     */
    public const STATUSES = [
        'draft',
        'signed',
        'transmitted',
        'accepted',
        'rejected',
    ];

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /**
     * Get the tenant that owns this DTE document.
     *
     * @return BelongsTo<Tenant, DteDocument>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Scope to documents with a specific status.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @param  string                                $status
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeWithStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope to documents belonging to a specific tenant.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @param  int                                   $tenantId
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }
}
