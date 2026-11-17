<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant
 *
 * Represents a registered taxpayer (contribuyente) in the multi-tenant DTE
 * Compliance Suite. Each tenant corresponds to a legal entity registered with
 * the El Salvador Ministerio de Hacienda, identified by NIT and NRC.
 *
 * @property int    $id
 * @property string $name               Legal business name (razón social)
 * @property string $nit                Número de Identificación Tributaria (unique)
 * @property string $nrc                Número de Registro de Contribuyente
 * @property string $economic_activity  CIIU economic activity code
 * @property string $municipality_code  MH municipality code (código de municipio)
 * @property bool   $is_active          Whether the tenant is active in the system
 *
 * @package App\Models
 */
class Tenant extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'tenants';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'name',
        'nit',
        'nrc',
        'economic_activity',
        'municipality_code',
        'is_active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /**
     * Get all DTE documents belonging to this tenant.
     *
     * @return HasMany<DteDocument>
     */
    public function dteDocuments(): HasMany
    {
        return $this->hasMany(DteDocument::class, 'tenant_id');
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Scope a query to only active tenants.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
