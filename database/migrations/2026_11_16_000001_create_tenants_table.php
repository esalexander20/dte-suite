<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Create the tenants table.
 *
 * Stores registered taxpayer (contribuyente) records. Each tenant corresponds
 * to a legal entity registered with the El Salvador Ministerio de Hacienda,
 * uniquely identified by their NIT (Número de Identificación Tributaria).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            // Primary key
            $table->id();

            // Legal business name (razón social / nombre comercial)
            $table->string('name', 250);

            // NIT — Número de Identificación Tributaria (e.g. "0614-010180-101-5")
            // Unique: each NIT may only appear once in the platform.
            $table->string('nit', 20)->unique();

            // NRC — Número de Registro de Contribuyente (e.g. "123456-7")
            $table->string('nrc', 15);

            // CIIU / MH economic activity code (actividad económica)
            $table->string('economic_activity', 10);

            // MH municipality code (código de municipio, 2+2 digits: dept+muni)
            $table->string('municipality_code', 4);

            // Soft-disable tenant without deleting records
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
