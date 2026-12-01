<?php

declare(strict_types=1);

/**
 * DTE Compliance Suite — Configuration
 *
 * Controls JWS signing, MH API integration, and PWA settings.
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Signing Private Key
    |--------------------------------------------------------------------------
    |
    | PEM-encoded RSA private key for JWS RS512 signing. In production this
    | should be loaded from a secrets manager (Vault, AWS Secrets Manager)
    | or an HSM — NEVER from this file.
    |
    | For the MVP skeleton this is loaded from the config file directly.
    | See B-022 for the production key management implementation.
    |
    */
    'signing_private_key' => env('DTE_SIGNING_PRIVATE_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | MH API Configuration
    |--------------------------------------------------------------------------
    |
    | Ministerio de Hacienda test/production API endpoints and credentials.
    |
    */
    'api_url'   => env('DTE_MH_API_URL', 'https://apitest.dtes.mh.gob.sv'),
    'api_user'  => env('DTE_MH_API_USER', ''),
    'api_password' => env('DTE_MH_API_PASSWORD', ''),
    'environment' => env('DTE_MH_ENVIRONMENT', 'test'), // 'test' | 'production'

    /*
    |--------------------------------------------------------------------------
    | Document Type Codes
    |--------------------------------------------------------------------------
    |
    | Valid DTE document type codes per the MH catalogue.
    |
    */
    'document_types' => [
        '01' => 'Factura de Consumidor Final',
        '03' => 'Crédito Fiscal',
        '05' => 'Nota de Crédito',
        '06' => 'Nota de Débito',
        '11' => 'Factura de Exportación',
    ],

    /*
    |--------------------------------------------------------------------------
    | PWA Settings
    |--------------------------------------------------------------------------
    |
    | Service worker and offline-first configuration for the React PWA.
    |
    */
    'pwa' => [
        'cache_name' => 'dte-suite-v1',
        'offline_ttl' => 3600, // seconds
        'max_queue_size' => 500,
    ],

];
