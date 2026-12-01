# Invoicing, Buyer GSTIN and Seller KYC Plan

Last reviewed: 1 December 2026

This file is the implementation tracker for three connected marketplace tasks:

1. Generate immutable purchase invoices from the backend and expose them to admin, web and mobile clients.
2. Optionally collect a buyer GSTIN at checkout and optionally save the verified tax profile.
3. Require seller KYC before a user can publish paid marketplace content.

> Important: DesignHub's marketplace/agent model, invoice issuer, GST responsibility, TDS/TCS treatment and credit-note responsibility must be confirmed in writing by an Indian Chartered Accountant before live tax invoices or seller payouts are enabled. Code must not guess these legal decisions.

## Progress summary

There are 15 high-level deliverables in this plan.

- [x] 11 completed foundations
- [~] 2 partially implemented foundations
- [ ] 1 pending deliverable

### Current implementation audit

| Status | Deliverable | Current state |
|---|---|---|
| Done | Server-side tax calculation foundation | `IndiaGstCalculator` calculates configured CGST/SGST or IGST amounts. |
| Done | Immutable payment tax snapshots | Payment orders and sale earnings store taxable value, GST components, state codes and commission GST values. |
| Done | Seller GST profile foundation | Users currently support tax state, GST registration flag and GSTIN; admin and profile APIs expose the existing fields. |
| Done | Purchase foundations | Design, folder and catalog purchases already exist with trusted paid status and payment references. |
| Done | Buyer billing state | Checkout supports a dedicated buyer billing profile, optional GSTIN, explicit save consent and an immutable payment-order snapshot. |
| Partial | Checkout tax breakdown | The backend returns a tax breakdown, but invoice identity data and invoice availability are not yet included. |
| Partial | Invoicing policy | The seller-to-buyer marketplace model is selected for implementation; final tax wording and statutory treatment still require CA confirmation before live invoices are enabled. |
| Done | Invoice database and numbering | Generic immutable tax documents and locked per-issuer, per-type, financial-year sequences are implemented. |
| Done | Invoice PDF generation | Paid purchases generate private PDFs with a stored SHA-256 integrity hash and retry support. |
| Done | Invoice APIs and admin UI | Buyer list/detail/secure-download APIs and admin purchase invoice status, generation, retry and download controls are implemented. |
| Done | Buyer GSTIN checkout API flow | Design, folder and catalog checkout APIs accept optional GSTIN identity/address data, validate it locally and save it only with explicit consent. Web checkout UI is complete; mobile remains pending. |
| Pending | GSTIN active verification | Current validation checks basic format/state prefix only; it does not prove that a GSTIN is active or belongs to the entered buyer. |
| Done | Seller KYC data model | Dedicated encrypted seller profile, payout account, private document and audit-event tables are implemented. |
| Done | Seller KYC workflow and selling gate | Draft, submission, manual admin review, verification and shared publish/payout capability enforcement are implemented. |
| Partial | Web and mobile integration | Web buyer billing/invoices and seller KYC are complete. Mobile billing, invoices and seller KYC screens remain pending. |

## Non-negotiable architecture rules

- The backend is the only trusted source for price, GST, commission, invoice totals and KYC status.
- Web and mobile clients display backend results; they must not calculate tax or decide whether a seller is allowed to publish.
- A paid order keeps an immutable snapshot of buyer, seller, item, price and tax data. Later profile edits must never modify an old invoice.
- Generate an invoice only after trusted payment verification succeeds, never merely after the client reports success.
- Invoice creation, invoice numbering and payment webhook handling must be idempotent.
- Sensitive PAN, bank, address and KYC documents must use encrypted/private storage and must never be written to ordinary logs.
- Existing paid purchases must remain downloadable even if a seller is later suspended or fails a future KYC review.

## Decision gate: confirm with CA before invoice implementation

- [x] Product decision: the seller is the supplier/issuer shown on the buyer invoice.
- [x] Product decision: DesignHub generates the seller-to-buyer invoice on the seller's behalf.
- [x] Product decision: DesignHub separately issues its commission/service-fee invoice to the seller.
- [ ] Confirm SAC/HSN classification for downloadable textile design/stitch files.
- [ ] Confirm product GST rate and place-of-supply rules for this digital marketplace.
- [ ] Confirm B2C, B2B, registered seller and unregistered seller document behavior.
- [ ] Confirm invoice numbering series and financial-year rules.
- [ ] Confirm refund, cancellation, credit-note and partial-refund treatment.
- [ ] Confirm whether GST TCS and income-tax TDS apply to this operating model.
- [ ] Confirm record-retention and accounting-export requirements.

### Selected marketplace invoice model

- **Seller -> Buyer:** the purchase invoice or approved equivalent document names the seller as supplier/issuer.
- **DesignHub on behalf of seller:** DesignHub generates, numbers, stores and securely delivers that document through the backend.
- **DesignHub -> Seller:** DesignHub generates a separate commission/service-fee invoice for its marketplace charges.
- The buyer document may identify DesignHub as the marketplace/payment facilitator, but not as the underlying supplier.
- The paid purchase stores immutable seller, buyer, item, price and tax snapshots so later profile changes cannot alter an issued document.

This is now the implementation baseline. CA confirmation is still required before production tax invoices are enabled, particularly for document naming, GST treatment, SAC/HSN, TCS/TDS and credit notes. The document engine should retain an explicit `issuer_type` so the model can be changed without redesigning the database.

## Phase 1: Buyer billing and optional GSTIN

### Recommended checkout UX

Before creating the Razorpay order, show a small **Billing details** step:

- Buyer state: required whenever GST must be calculated.
- `I have a GSTIN`: optional toggle.
- GSTIN: required only when the toggle is on.
- Legal/business name: required for a GST invoice; preferably populated from a verified GST lookup.
- Billing address and PIN code: collect the invoice fields approved by the CA.
- `Save these billing details to my profile`: optional, unchecked by default.

Skipping GSTIN means a B2C/unregistered-recipient checkout. It must not automatically remove GST from an otherwise taxable purchase. GST applicability is based on the approved supply rules, not merely on whether the buyer enters a GSTIN.

### Backend work

- [x] Add a dedicated buyer billing/tax profile instead of overloading seller-only fields.
- [x] Add normalized GSTIN, legal name, trade name, billing address, state code and PIN code.
- [x] Add `gstin_verification_status`: `not_provided`, `unverified`, `verified`, `failed`, `expired`.
- [ ] Store verification provider, verified legal name, taxpayer status, verification reference and `verified_at`.
- [x] Accept billing details in checkout preview and order creation for design, folder and catalog purchases.
- [x] Add an explicit `saveToProfile` boolean; never silently overwrite the user's profile.
- [x] Snapshot submitted/verified billing details onto the payment order before payment.
- [x] Copy the snapshot to the purchase invoice after payment verification.
- [x] Never trust a client-supplied tax amount, tax rate, seller identity or invoice total.

### GSTIN validation levels

#### Level 1: local validation

DesignHub can perform these checks without an external API:

- Normalize to uppercase and remove spaces.
- Require exactly 15 characters.
- Validate the GSTIN structure.
- Ensure the first two digits are a valid Indian state/UT code.
- Ensure the state prefix matches the selected billing state.
- Validate the GSTIN checksum.

Local validation only proves that the value is structurally possible. It does **not** prove that the GSTIN exists, is active, or belongs to the buyer.

#### Level 2: active taxpayer verification

For genuine verification, check at least:

- GSTIN exists.
- Registration status is active.
- Legal/trade name returned by the source.
- State and principal place of business match the billing profile.
- Taxpayer type/composition status when relevant.

The official GST Portal provides a captcha-protected manual **Search Taxpayer** facility. It is useful for manual admin review but should not be scraped. Automated production verification should use an authorized GST Suvidha Provider (GSP) or another contracted GST verification provider with appropriate consent, security and audit terms.

Official references:

- [GST Portal: Search Taxpayer manual](https://tutorial.gst.gov.in/userguide/taxpayersdashboard/Search_Taxpayer_manual.htm)
- [GST taxpayer welcome kit and GSTIN authenticity check](https://tutorial.gst.gov.in/downloads/news/welcome_kit_for_new_taxpyers.pdf)

### Buyer GSTIN tests

- [x] Checkout without GSTIN succeeds as the approved B2C flow.
- [x] Invalid format, state prefix and checksum are rejected locally.
- [ ] Inactive/cancelled GSTIN is rejected or sent for manual review.
- [ ] Verified legal name is shown before payment.
- [x] Same-state purchase produces the approved CGST + SGST split.
- [x] Different-state purchase produces the approved IGST line.
- [x] Save checkbox updates the buyer profile; unchecked checkout leaves it unchanged.
- [x] Later profile changes do not change an old payment snapshot. Invoice snapshot coverage remains part of Phase 2.

## Phase 2: Backend invoice engine

### Proposed database structure

Create a generic `tax_documents` table usable by design, folder and catalog purchases.

Suggested fields:

```text
id
public_id
document_type                 invoice | bill_of_supply | credit_note | commission_invoice
document_number
financial_year
purchase_type                 design | folder | catalog
purchase_id
payment_order_id
currency
issuer_snapshot_json
recipient_snapshot_json
item_snapshot_json
tax_snapshot_json
subtotal_paise
cgst_paise
sgst_paise
igst_paise
total_paise
status                        issued | void | replaced
pdf_disk
pdf_path
pdf_sha256
issued_at
replaced_by_id
created_at
updated_at
```

Recommended constraints:

- Unique `(document_type, financial_year, document_number)`.
- One active buyer invoice per paid purchase.
- Foreign keys should preserve the document snapshot even if a catalog item is later removed.

### Invoice number service

- [x] Allocate the next number inside a database transaction with a locked counter row.
- [x] Keep a separate sequence per issuer, document type and financial year.
- [x] Never derive the next number with `COUNT(*) + 1`.
- [x] Never reuse a number after failure, void or deletion.
- [x] Make generation idempotent using the paid purchase/payment identifier.

### Invoice contents

Exact fields depend on CA approval. The backend should be capable of rendering:

- Document type, unique number and issue date.
- Supplier/issuer legal name, address and GSTIN when applicable.
- Recipient name, billing address and GSTIN when provided/verified.
- Purchase ID, payment ID and item description.
- SAC/HSN, taxable value and currency.
- CGST, SGST or IGST rate and amount as separate lines.
- Grand total and amount-in-words if required.
- Place of supply and reverse-charge indicator where applicable.
- Seller/platform identity according to the approved marketplace model.
- A verification URL or QR code that resolves to an authenticated document record.

Official invoice-field reference:

- [CBIC: Tax Invoice, Credit and Debit Notes](https://cbic-gst.gov.in/gst-invoice-rules.html)

### Generation and storage

- [x] Generate the invoice after the payment webhook/service marks the purchase paid.
- [x] Render PDF on the backend from an immutable snapshot.
- [x] Store PDFs on a private disk, not under a public predictable URL.
- [x] Store a SHA-256 hash so document integrity can be checked.
- [x] Serve downloads through authorization plus an expiring signed route.
- [ ] Queue PDF generation and retry safely without allocating another invoice number.
- [ ] Add an admin action to retry failed rendering without modifying the snapshot.

### Invoice APIs

- [ ] `GET /api/v1/purchases/{type}/{id}/invoice` returns document metadata and a signed download URL.
- [ ] Add `invoiceAvailable`, `invoiceNumber`, `issuedAt` and `invoiceDownloadUrl` to purchase details.
- [ ] Add an authenticated buyer invoice list endpoint if the purchase list is not sufficient.
- [ ] Add admin invoice list/detail/download endpoints and permission checks.
- [ ] Return `202 processing` while asynchronous PDF generation is pending.
- [ ] Never return filesystem paths or sensitive KYC documents through an invoice API.

### Invoice admin UI

- [ ] Invoice list with number, purchase, buyer, seller/issuer, amount, type, date and status.
- [ ] Filters for financial year, document type, status and GSTIN.
- [ ] Detail page showing the exact stored snapshot and PDF hash.
- [ ] Retry-render action for failed documents.
- [ ] No edit action for an issued invoice; corrections use the approved credit-note/replacement flow.

### Invoice client work

- [ ] Web purchase history: show invoice status and download button.
- [ ] Mobile purchase history: show invoice status and download/share button.
- [ ] Checkout: show billing/GST details before Razorpay opens.
- [ ] Payment success: show invoice processing/available state.

## Phase 3: Seller KYC before selling

### Recommended product rule

Recommended experience:

- Any user may browse and buy.
- A seller may optionally prepare a private draft while KYC is incomplete.
- Publishing a paid design, folder or catalog is blocked until KYC is `verified`.
- Withdrawal and automatic settlement remain blocked unless both KYC and payout account requirements are satisfied.

If the business wants the stricter rule requested initially, block creation as well as publishing. The backend should expose separate capabilities so this can change without rewriting clients:

```json
{
  "canCreateDraft": true,
  "canPublish": false,
  "canWithdraw": false,
  "kycStatus": "not_started",
  "nextAction": "complete_kyc"
}
```

### Minimum seller data to collect

Collect only what the approved KYC/payout provider and legal review require:

- Seller type: individual, sole proprietor, partnership, LLP, company or other approved type.
- Legal name and display/business name.
- Verified email and mobile number.
- PAN and PAN verification status.
- Date of birth for individuals or incorporation date for entities, if required.
- Registered/residential address, state and PIN code.
- GST registration status, GSTIN and verification result when applicable.
- Bank account holder name, account number, IFSC and verification result.
- Cancelled cheque/bank proof only when provider verification requires it.
- Identity/address documents only when legally/provider required.
- Seller agreement version, consent, IP ownership declaration and acceptance timestamp.

Do not collect Aadhaar images or excessive identity documents merely because they may be useful later. Prefer a provider-hosted KYC flow where possible so DesignHub stores provider references/status instead of raw identity documents.

### Proposed tables

#### `seller_profiles`

```text
user_id
seller_type
legal_name
business_name
pan_encrypted
pan_last_four
pan_verification_status
tax_state_code
gst_registered
gstin
gstin_verification_status
address_encrypted_json
kyc_status
kyc_submitted_at
kyc_verified_at
kyc_rejected_at
rejection_reason
reviewed_by
provider
provider_reference
agreement_version
agreement_accepted_at
```

#### `seller_kyc_documents`

```text
seller_profile_id
document_type
private_disk
encrypted_path
original_name
mime_type
size_bytes
sha256
verification_status
uploaded_at
```

#### `seller_payout_accounts`

Store encrypted bank details, masked display values, verification status and provider linked-account identifiers separately from the public user profile.

#### `seller_kyc_events`

Append-only audit log for submission, review, approval, rejection, resubmission, suspension and provider callbacks.

### KYC statuses

Use an explicit state machine:

```text
not_started -> draft -> submitted -> under_review -> verified
                                      |-> needs_action -> submitted
                                      |-> rejected
verified -> suspended
```

### KYC backend work

- [x] Add seller profile, documents, payout accounts and audit-event migrations/models.
- [x] Add encrypted casts/storage for sensitive fields.
- [x] Add seller KYC read/update/submit APIs.
- [ ] Add private document upload with strict MIME inspection and malware-safe handling.
- [x] Add admin review list/detail/approve/reject/request-changes actions.
- [x] Add permissions and immutable reviewer audit events.
- [x] Add one backend policy/service used by design, folder and catalog create/publish endpoints.
- [x] Block withdrawal/automatic payout until the approved verification conditions are met.
- [x] Handle verified-profile changes by requiring re-verification where necessary.
- [ ] Add retention/deletion rules after legal review.

### KYC web/mobile work

- [x] Show a seller onboarding checklist and current status.
- [x] Explain why each field/document is requested.
- [x] Allow save draft, submit, and resubmit after `needs_action`.
- [x] Display rejection/request-change reason clearly.
- [x] Disable primary publish actions with a link to complete KYC; backend still protects direct requests.
- [x] Keep backend enforcement even if a client hides or bypasses the UI.

### KYC tests

- [ ] Unverified user can buy but cannot publish a paid item.
- [ ] Draft behavior matches the selected product rule.
- [ ] Verified seller can publish design, folder and catalog items.
- [ ] Suspended/rejected seller cannot publish or request payout.
- [ ] Existing buyers retain access to already purchased files.
- [ ] Only authorized reviewers can view sensitive KYC data.
- [ ] Sensitive values and document paths never appear in logs or ordinary API responses.
- [ ] Duplicate provider callbacks do not create duplicate status events.

## Recommended implementation order

1. Use the selected seller-issued/DesignHub-generated model for implementation, and obtain CA confirmation before enabling production tax invoices.
2. Add buyer billing profile and local GSTIN validation/checksum.
3. Integrate an approved GSTIN verification provider or explicitly use manual admin verification for the first release.
4. Snapshot buyer billing identity in all three payment-order flows.
5. Add `tax_documents`, financial-year sequence and immutable invoice snapshot service.
6. Generate and securely download backend PDFs for design purchases.
7. Reuse the same service for folder and catalog purchases.
8. Add invoice admin, web and mobile API/UI support.
9. Add seller KYC schema, private storage and admin review workflow.
10. Enforce a shared KYC capability policy across design, folder, catalog and payout services.
11. Complete security, accounting and end-to-end test cases before enabling live mode.

## Definition of done

This project is complete only when:

- [ ] The CA-approved issuer and GST rules are documented and versioned.
- [ ] Every verified paid purchase has exactly one correct active invoice or approved equivalent document.
- [ ] Invoice totals exactly reconcile with the payment-order and sale-earning snapshots.
- [ ] Buyer GSTIN is optional, locally validated and verified through an approved method when claimed as verified.
- [ ] Buyer profile save is explicit and old invoices remain immutable.
- [ ] Seller publishing and payout capability is centrally controlled by KYC status.
- [ ] Admin, web and mobile use the same backend API states and calculations.
- [ ] Sensitive tax/KYC data is encrypted, access-controlled, auditable and absent from application logs.
- [ ] Refund/credit-note behavior is implemented before production refunds are enabled.

