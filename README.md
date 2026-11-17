# DTE Compliance Suite

**Internal codename:** `dte-suite`
**Sprint deliverable:** B-019 — MVP Skeleton
**Company:** Garappge Development SA de CV

---

## Overview

DTE Compliance Suite is a **multi-tenant Laravel 12** application for El Salvador electronic invoicing (DTE — _Documentos Tributarios Electrónicos_) compliance with the **Ministerio de Hacienda (MH)** tax authority.

### Key Features (MVP Scope)

| Feature | Description |
|---|---|
| **JWS RSA-SHA512 Signing** | Signs DTE JSON documents using RS512 (RSA + SHA-512) per MH spec, returning compact JWS serialization |
| **Multi-Tenant Architecture** | Each tenant maps to a registered taxpayer (NIT/NRC) with isolated document records |
| **MH API Integration** | Transmits signed DTEs to Ministerio de Hacienda test/production environment via REST |
| **PWA Offline-First** | Frontend (React) supports offline queue with sync when connectivity is restored |
| **Document Lifecycle** | Tracks DTE status: `draft → signed → transmitted → accepted/rejected` |

### Supported DTE Document Types

| Code | Type |
|---|---|
| `01` | Factura de Consumidor Final |
| `03` | Crédito Fiscal |
| `05` | Nota de Crédito |
| `06` | Nota de Débito |
| `11` | Factura de Exportación |

---

## Architecture

```
app/
├── Http/Controllers/
│   └── DteController.php       # Transmit & retrieve DTE documents
├── Models/
│   ├── Tenant.php              # Taxpayer tenant (NIT/NRC)
│   └── DteDocument.php         # DTE document record + MH response
└── Services/
    └── DteSigningService.php   # JWS RS512 signing & verification

database/migrations/
├── 2026_11_16_000001_create_tenants_table.php
└── 2026_11_16_000002_create_dte_documents_table.php

routes/
└── api.php                     # POST /api/dte/transmit, GET /api/dte/{id}

tests/Unit/
└── DteSigningServiceTest.php   # PHPUnit unit tests for signing service
```

---

## Requirements

- PHP ^8.4
- Laravel ^12.0
- MySQL 8+ or PostgreSQL 15+
- OpenSSL extension (for RSA key operations)

## Setup (dev)

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

## Environment Variables (MH Integration)

```env
MH_API_URL=https://apitest.dtes.mh.gob.sv
MH_API_TOKEN=
MH_ENVIRONMENT=TEST   # TEST | PRODUCTION
```

---

## Sprint Notes

- **B-019** (Sprint 13, Day 1): This commit is the architecture skeleton only.
- Actual MH API client implementation is tracked in **B-020**.
- PWA shell and React frontend tracked in **B-021**.
- Production key management (HSM/Vault) tracked in **B-022**.

---

_Garappge Development SA de CV — Confidential_
