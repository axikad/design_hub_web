# Design report API

## Submit a report

`POST /api/v1/designs/{designId}/reports`

Requires an authenticated Bearer token and an `Idempotency-Key` header (maximum 100 characters).

```json
{
  "reason": "copyright_infringement",
  "explanation": "Optional details, maximum 1,000 characters."
}
```

Allowed reasons are `copyright_infringement`, `inappropriate_content`, `misleading_listing`, `fraud_suspicious`, and `other`. Only listed, currently published designs can be reported. A creator cannot report their own design.

A new report returns HTTP 201. Retrying the same payload with the same authenticated user and idempotency key returns the existing report with HTTP 200. Reusing the key for different report data returns HTTP 409.

```json
{
  "success": true,
  "message": "Design report submitted.",
  "data": {
    "id": "report_123",
    "designId": "design_123",
    "reason": "copyright_infringement",
    "status": "pending",
    "createdAt": "2026-12-22T12:00:00Z"
  }
}
```

Submissions are limited to 10 reports per authenticated user per minute.

## Moderation

Authorized staff can open `/admin/design-reports`. `design_reports.read` allows queue access; `design_reports.manage` allows status and moderation-note updates. Supported statuses are `pending`, `under_review`, `resolved`, and `dismissed`.

## Migration

Migration `2026_12_23_010000_create_design_reports_table.php` creates `design_reports`, its idempotency and queue indexes, and the two moderation permissions. Deploy with:

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
```
