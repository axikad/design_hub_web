# Principal Reseller Model: Admin and Backend Change Plan

## Document purpose

This document describes the admin-panel and backend changes required to move Textile Design Hub (TDH) from the current seller/commission-style flow to the proposed **principal reseller model**.

It is a planning document only. It does not change production behaviour.

## Master implementation checklist

Use this section as the main progress tracker. Mark an item with `[x]` only after its code, tests and review are complete.

### A. Business and CA decisions

**Status: Complete.** These decisions are the locked implementation baseline. Do not reopen them during development unless the owner or CA provides a new instruction.

- [x] Confirm the principal-reseller model for the exact TDH creator arrangement.
- [x] Confirm the creator supply value used for creator-to-TDH invoices (creator share of the marketplace base price; initial default 80%).
- [x] Confirm the HSN/SAC and buyer GST rate (planned default: SAC 997333 at 18%).
- [x] Confirm the creator-to-TDH GST classification and rate (planned default: SAC 997333 at 18%).
- [x] Confirm place-of-supply rules for buyer and creator invoices.
- [x] Confirm whether the stored handwritten-signature image and authorization are acceptable.
- [x] Confirm creator invoice numbering and financial-year rules.
- [x] Confirm whether one consolidated creator invoice per settlement period is acceptable.
- [x] Set the initial implementation scope to GST only; keep TDS and GST TCS disabled pending a separate compliance review before live payouts.
- [x] Confirm credit-note, cancellation and refund treatment.

Recorded decisions:

- TDH will operate under the principal reseller model.
- TDH will issue the TDH-to-buyer invoice.
- The marketplace price entered for a listing is the pre-GST base price.
- The initial commercial split is 80% creator supply value and 20% TDH margin. Admin changes the TDH margin for future orders; the creator share is calculated automatically as the balance to 100%.
- No minimum TDH net-margin rule is enforced after referral deductions.
- TDH-to-buyer supplies will use the planned default SAC 997333 at 18% GST.
- Creator-to-TDH supplies will use the planned default SAC 997333 at 18% GST for GST-registered creators.
- SAC and GST rates will remain admin-configurable and will be snapshotted on every applicable transaction.
- The first implementation will calculate GST only. TDS and GST TCS will remain disabled and display zero until a separate CA/compliance review approves their rules.
- GST-registered creators will provide a one-time creator-to-TDH invoice authorization during GST KYC.
- The authorization will collect one handwritten signature using Draw signature or Upload/take photo.
- A separate authorization OTP is not planned initially.
- Non-GST creators will not see the GST invoice-authorization fields.
- Creator-to-TDH place of supply will use TDH's registered Gujarat location as the registered recipient location. A Gujarat creator uses CGST + SGST; a creator in another state uses IGST.
- TDH-to-buyer place of supply will use the buyer's GSTIN state when provided, otherwise the buyer's address/profile state. If neither is available, the configured TDH supplier state is the fallback.
- Buyer GSTIN remains optional, but the system should retrieve or collect the buyer's state for an accurate tax split.
- Creator invoice numbering will use a creator-specific series that is unique within each financial year. The implementation must keep the final serial format within applicable GST invoice limits.
- The system will generate one consolidated creator-to-TDH invoice per creator settlement period for a GST-registered creator.
- Issued invoices will remain immutable. A cancellation, return or post-invoice refund will create a linked credit note or reversal record rather than editing the original invoice.

### B. Safety and pricing foundation

**Status: Direct replacement approved.** TDH is still in test mode and test financial transactions have been reset, so a separate legacy pricing version is not required.

- [x] Approve direct replacement of the old commission calculation with the principal-reseller calculation.
- [x] Confirm that preserving legacy test-order calculations is not required.
- [x] Replace the existing shared pricing calculation for designs, folders and catalogs.
- [x] Add immutable principal-reseller calculation snapshots to all new orders.
- [x] Add tests for the new principal-reseller pricing behaviour.

Do not build parallel `legacy_commission` and `principal_reseller_v1` engines. Reuse and simplify the existing services, but keep one shared calculation path so design, folder and catalog results cannot drift apart.

### C. KYC invoice authorization

- [x] Add the creator invoice-authorization database table and model.
- [x] Add authorization status, agreement version and GST snapshot storage.
- [x] Add private signature-image storage and authorized preview endpoint.
- [x] Add the authorization API to the existing GST KYC section.
- [x] Add the authorization agreement checkbox.
- [x] Add the Draw signature option.
- [x] Add the Upload/take-photo signature option.
- [x] Add signature preview, Clear, Replace and Remove actions.
- [x] Add acceptance timestamp, IP and user-agent audit data.
- [x] Add the immutable agreement snapshot and hash.
- [x] Add admin authorization review UI inside the GST KYC card.
- [x] Add Approve and Needs correction actions.
- [x] Lock approved authorization data.
- [ ] Add revocation and reauthorization handling.
- [ ] Require reauthorization after a GSTIN or material agreement change.
- [x] Add authorization privacy, ownership and locking tests.

### D. Admin principal-reseller settings

- [x] Add the Principal reseller pricing settings panel.
- [x] Add an editable TDH margin setting and a read-only calculated creator share.
- [x] Calculate creator share as 100% minus TDH margin.
- [x] Validate that referral rewards cannot exceed the TDH margin.
- [x] Add buyer GST configuration for TDH sales.
- [x] Add creator-to-TDH GST configuration.
- [ ] Add principal-reseller terms version and effective date.
- [ ] Add the private TDH tax-profile settings panel.
- [ ] Add TDH legal name, trade name, GSTIN and registered address.
- [ ] Add TDH state, state code and PIN code.
- [ ] Add buyer-invoice prefix and financial-year numbering settings.
- [ ] Add permissions and audit records for sensitive settings.
- [ ] Retire the old seller-commission and commission-GST settings from calculations and UI.

### E. Add Design and listing terms

- [x] Keep the concise Selling price (INR) field label and explain the pre-GST amount in the pricing breakdown.
- [x] Show creator supply value/estimated earning in the pricing preview.
- [x] Show TDH margin in the pricing preview.
- [x] Show buyer GST and final buyer payable amount.
- [x] Show creator-to-TDH GST separately for a GST-registered creator.
- [ ] Add the design ownership and licensing confirmation.
- [ ] Store the accepted creator-terms version and timestamp.
- [ ] Prevent admin from accepting creator legal terms on the creator's behalf.
- [ ] Allow incomplete listings to be saved as drafts.
- [ ] Require verified KYC before publication.
- [ ] Require active invoice authorization before publishing for a GST creator.
- [ ] Apply price and terms changes only to future orders.
- [x] Update the creator web Add Design UI.
- [x] Update the admin Add Design UI.
- [x] Update the mobile Add Design API contract and handoff documentation.

### F. Buyer checkout and invoices

- [x] Calculate buyer GST from TDH's tax state and the buyer's place of supply.
- [x] Apply buyer GST regardless of the creator's GST-registration status.
- [x] Keep optional buyer GSTIN behaviour working.
- [x] Prevent buyer GST from entering creator earnings.
- [x] Change the buyer invoice issuer from the creator to TDH.
- [x] Snapshot TDH, buyer, item, tax and payment details on the invoice.
- [x] Add the pricing-model version to the buyer invoice record.
- [x] Update invoice PDF wording and layout for TDH as supplier.
- [x] Add CGST/SGST and IGST checkout tests.
- [x] Add GST and non-GST creator checkout tests.

### G. Creator earnings, settlement and payout

- [x] Separate creator base earning from creator GST.
- [ ] Preserve referral rewards as deductions from TDH margin only.
- [x] Add creator GST-registration and state snapshots to sale earnings.
- [x] Add creator settlement-document tables and models.
- [x] Group eligible earnings into a settlement period.
- [x] Generate creator-to-TDH tax invoices for GST creators.
- [x] Generate settlement statements for non-GST creators.
- [x] Apply the stored signature only under the approved authorization.
- [x] Generate private, locked PDFs with SHA-256 hashes.
- [x] Link every settlement document to its included earnings.
- [x] Add admin review and approval actions.
- [x] Link the finalized settlement document to payout processing.
- [ ] Add refund, reversal and credit-note handling.
- [x] Add invoice-number uniqueness and immutability tests.

### H. Folder and catalog parity

- [ ] Update folder creation and pricing preview.
- [ ] Update catalog creation and pricing preview.
- [x] Update folder checkout and TDH buyer invoices.
- [x] Update catalog checkout and TDH buyer invoices.
- [ ] Update folder creator settlement treatment.
- [ ] Update catalog creator settlement treatment.
- [ ] Verify that design, folder and catalog calculations match.

### I. Rollout and production verification

- [x] Separate test and live invoice/settlement numbering series.
- [x] Add an explicit test-document watermark and environment-specific private PDF paths.
- [x] Isolate buyer invoice APIs and purchase uniqueness by payment environment.
- [x] Add Razorpay test/live credential selection and key-prefix protection.
- [ ] Complete test-mode examples for GST and non-GST creators.
- [ ] Reconcile calculation examples with the CA.
- [ ] Verify admin permissions and audit trails.
- [ ] Verify private access to signatures, KYC records and invoices.
- [ ] Verify reset test orders do not remain in the financial workflow.
- [ ] Configure TDH's verified production tax profile.
- [ ] Set the principal-reseller effective date.
- [ ] Enable the principal-reseller calculation for all new orders.
- [ ] Monitor the first test settlements and invoices.
- [ ] Obtain final CA approval before enabling live-money transactions.

## Proposed business flow

1. A creator completes seller KYC.
2. A GST-registered creator gives TDH a one-time authorization to generate creator-to-TDH tax invoices on the creator's behalf.
3. The creator uploads a design and sets its marketplace base price before GST.
4. The creator licenses/supplies the design to TDH under the accepted creator terms.
5. TDH resells the design to the buyer.
6. TDH issues the buyer invoice in TDH's name.
7. The creator's earning and TDH margin are calculated from the pre-GST marketplace price.
8. During settlement:
   - a GST-registered creator receives a creator-to-TDH tax invoice generated under the authorization; or
   - a non-GST creator receives a settlement statement.
9. Admin reviews the settlement and completes the payout.

## Important accounting example

Assume:

- Marketplace price before GST: Rs.100
- Creator share: 80%
- TDH margin: 20%
- Buyer GST: 18%

Buyer side:

- Base price: Rs.100
- Buyer GST: Rs.18
- Buyer pays TDH: Rs.118

Creator side:

- Creator supply value/earning: Rs.80
- TDH gross margin before referral and other allowed adjustments: Rs.20

If the creator is GST registered and the applicable creator-to-TDH GST rate is 18%:

- Creator invoice taxable value: Rs.80
- Creator GST: Rs.14.40
- Creator-to-TDH invoice total: Rs.94.40

If the creator is not GST registered:

- Creator settlement value: Rs.80
- Creator GST: Rs.0
- Generate a settlement statement rather than a creator tax invoice.

The CA must confirm the creator supply classification, GST rate, place-of-supply rule, invoice timing and any TDS/TCS treatment before live rollout.

## Current implementation findings

The current code follows the older seller/commission-style model:

- Buyer GST is applied only when the creator is GST registered.
- The creator's tax state is used to determine buyer CGST/SGST or IGST.
- Buyer GST is included in the seller wallet calculation.
- GST and non-GST creators may use different platform commission percentages.
- GST on platform commission is deducted from the creator's earning.
- Buyer invoices are currently generated with the creator as issuer.
- KYC verification controls publication, but invoice authorization does not exist.
- Designs, folders and catalogs use the same old financial assumptions.

Primary code areas:

- `app/Services/MarketplacePricingPreviewService.php`
- `app/Services/CommissionCalculator.php`
- `app/Services/IndiaGstCalculator.php`
- `app/Services/BuyerCheckoutPricingService.php`
- `app/Services/SaleEarningService.php`
- `app/Services/TaxDocumentService.php`
- `app/Services/RazorpayPaymentService.php`
- `app/Services/RazorpayFolderPaymentService.php`
- `app/Services/RazorpayCatalogPaymentService.php`
- `app/Services/MarketplacePaymentSettings.php`
- `app/Services/SellerKycService.php`
- `resources/js/pages/admin/settings/seller-payments.tsx`
- `resources/js/pages/admin/designs/form.tsx`
- `resources/js/components/marketplace-pricing-preview.tsx`

## 1. Seller KYC admin changes

Keep the existing four KYC sections:

1. Identity verification
2. Address verification
3. Payout bank verification
4. GST registration

Do not create a fifth KYC section. Extend the existing **GST registration** section.

### GST-registered creator fields

Continue collecting:

- GSTIN
- GST legal/trade details already supported by KYC
- GST certificate

Add:

- Invoice authorization agreement text
- Agreement acceptance checkbox
- Handwritten signature input
- Agreement version
- Authorization status
- Accepted date and time
- Accepted user ID
- IP address and user-agent/device audit information
- GST details snapshot used when the authorization was accepted
- Final authorization document/PDF hash
- Revoked date, if applicable
- Reauthorization reason, if applicable

### Signature input

Offer two UI options that save one final signature image:

- **Draw signature** on a signature pad
- **Upload or take photo** of a handwritten signature

Only one method is required. Show a preview with Clear, Replace and Remove actions before submission.

Supported formats should be limited to JPG, PNG and WebP. Store the file privately and serve it only through an authorized preview endpoint.

### Authorization wording

Proposed wording for CA review:

> I authorize Textile Design Hub to generate and issue creator-to-TDH tax invoices on my behalf using my verified GST details and creator-specific invoice series. I authorize Textile Design Hub to reproduce my stored handwritten signature on those invoices solely for this purpose.

### OTP decision

A separate OTP is not planned initially. Evidence will consist of:

- authenticated creator account;
- explicit agreement checkbox;
- handwritten signature image;
- agreement and GST snapshot;
- timestamp, IP and device audit record; and
- immutable final authorization record.

Add OTP later only if required by the CA or legal review.

### Admin review UI

Inside the GST KYC card, admin should be able to see:

- verified GST details;
- GST certificate preview;
- complete authorization statement;
- signature preview;
- agreement version;
- accepted date/time;
- authorization status; and
- audit summary.

Admin actions:

- Approve GST section and authorization
- Request correction with a note
- View/download the finalized authorization record
- Mark authorization as needing reauthorization

After approval, creator-editable authorization data must be locked.

### Reauthorization rules

Require a new authorization when:

- GSTIN changes;
- GST legal identity changes materially;
- the creator revokes authorization;
- TDH materially changes the agreement; or
- admin invalidates the authorization for a recorded reason.

## 2. Admin financial settings changes

The current seller-payment settings describe a commission marketplace. The principal reseller model requires different terminology and calculations.

### Replace or retire old settings

Retire from new-model calculations:

- GST-registered seller commission
- Non-GST seller commission
- GST on platform commission

Remove old settings from the UI and stop using them in calculations. Legacy database columns may be removed through a later cleanup migration after confirming that no retained financial record references them.

### Add principal-reseller settings

Add a dedicated **Principal reseller pricing** panel:

- Enable principal reseller model
- Creator share percentage
- TDH margin percentage
- Buyer GST enabled
- Buyer GST percentage
- Creator-to-TDH GST percentage
- Principal reseller terms version
- Effective-from timestamp

Creator share plus TDH margin must equal 100%.

Referral percentages must be validated against the TDH margin so combined referral rewards cannot make the TDH retained margin negative.

### Add TDH tax profile settings

Add a private admin-only **TDH tax profile** panel:

- TDH legal name
- TDH trade name
- TDH GSTIN
- Registered address
- State and state code
- PIN code
- Buyer invoice prefix/series
- Financial-year numbering configuration
- Applicable HSN/SAC or classification configured after CA confirmation
- Authorized signatory details, if required

Sensitive tax settings must have update permissions and an audit trail.

## 3. Admin Add Design changes

Admin Add Design currently supports choosing the seller and uses the same seller pricing preview. It must follow the same rules as creator Add Design.

### Price field

Rename:

- `Price (INR)` or `Selling price` 

### Pricing preview

Show:

- Marketplace base price before GST
- Creator share percentage
- Creator supply value/estimated earning
- TDH margin percentage
- TDH margin amount
- Buyer GST percentage and amount
- Estimated buyer payable amount

For GST-registered creators, optionally show a clearly separated estimate:

- Creator-to-TDH GST amount
- Estimated creator invoice total

Do not combine buyer GST with creator wallet earnings.

### Ownership and licensing confirmation

Require a creator listing confirmation such as:

> I confirm that I own or am authorized to license this design and allow Textile Design Hub to market and resell it under the accepted creator terms.

Store:

- accepted creator-terms version;
- acceptance timestamp; and
- actor who accepted the terms.

For admin-created listings, record whether the creator had already accepted the current terms. Admin should not silently accept creator legal terms on the creator's behalf.

### Publication rules

Admin may save a listing as draft when requirements are incomplete.

Publishing must require:

- verified seller KYC;
- accepted current creator listing terms; and
- for a GST-registered creator, an active approved invoice authorization.

Admin should not bypass these rules by selecting a seller manually.

### Price edits

A price or share-setting change applies only to future orders.

Existing paid orders must retain their original:

- base price;
- creator share;
- TDH margin;
- buyer GST;
- creator GST status;
- referral percentages; and
- applicable model version.

## 4. Central principal-reseller pricing engine

Replace the existing commission calculation with one shared principal-reseller pricing service used by:

- designs;
- folders; and
- catalogs.

The new engine should return separately named values:

- `marketplaceBasePaise`
- `creatorShareBasisPoints`
- `creatorSupplyPaise`
- `tdhMarginBasisPoints`
- `tdhMarginPaise`
- `buyerGstBasisPoints`
- `buyerGstPaise`
- `buyerPayablePaise`
- `creatorGstRegistered`
- `creatorGstBasisPoints`
- `creatorGstPaise`
- `creatorInvoiceTotalPaise`
- `pricingModel` (`principal_reseller`)
- `termsVersion`

Avoid reusing ambiguous legacy names such as `commission_gst_paise` for the new model.

## 5. Buyer checkout and TDH invoice changes

Under the principal reseller model:

- TDH is the supplier shown on the buyer invoice.
- Buyer GST is based on TDH's tax state and the buyer's place of supply.
- Buyer GST does not depend on whether the creator has a GSTIN.
- Buyer GST is not credited to the creator wallet.
- Buyer GST is recorded as TDH's output-tax component.
- Buyer billing GSTIN remains optional unless the buyer requests a GST business invoice.

Change the buyer tax-document issuer snapshot from the creator to TDH.

The generated buyer invoice must snapshot:

- TDH tax identity;
- buyer billing identity;
- item details;
- base price;
- CGST/SGST or IGST;
- final amount;
- payment reference;
- invoice number and financial year; and
- pricing model version.

## 6. Sale earning and wallet changes

The creator wallet must not receive buyer GST.

For the new model, separate:

- creator base earning/supply value;
- creator GST payable through the creator-to-TDH invoice, where applicable;
- TDS/TCS or other deductions, only after CA confirmation;
- referral rewards funded from TDH margin; and
- final payout amount.

Do not call creator GST `buyer GST` or `commission GST` in the ledger.

All amounts must be stored in paise with an immutable calculation snapshot.

## 7. Creator settlement documents

### GST-registered creator

At settlement finalization:

1. Gather eligible creator earnings for the settlement period.
2. Total the creator taxable supply value.
3. Determine CGST/SGST or IGST using the CA-approved place-of-supply rule.
4. Generate one creator-to-TDH invoice using the creator-specific series.
5. Use the verified creator GST snapshot and approved authorization.
6. Reproduce the stored handwritten signature only as allowed by the authorization and CA approval.
7. Save a locked PDF and SHA-256 hash.
8. Link the invoice to the included sale earnings and payout.

Suggested status flow:

`draft -> generated -> approved -> issued -> included_in_payout -> paid`

### Non-GST creator

Generate a settlement statement containing:

- settlement period;
- included sales;
- creator base earning;
- permitted deductions;
- referral information where relevant; and
- final payout amount.

Do not label it as a GST tax invoice.

## 8. Folder and catalog scope

Folders and catalogs currently share the existing payment and earning logic. They must move to the same versioned pricing engine.

Required parity:

- marketplace base price before GST;
- creator share and TDH margin;
- buyer GST based on TDH;
- TDH buyer invoice;
- creator settlement treatment;
- referrals from TDH margin; and
- immutable order snapshot.

Fixing only designs would leave inconsistent accounting across marketplace products.

## 9. Suggested database additions

Exact table names may change during implementation.

### Creator invoice authorizations

Suggested table: `creator_invoice_authorizations`

- `id`
- `public_id`
- `user_id`
- `seller_profile_id`
- `status`
- `agreement_version`
- `agreement_text_snapshot`
- `agreement_sha256`
- `gst_snapshot`
- `signature_disk`
- `signature_path`
- `signature_sha256`
- `signature_source` (`drawn` or `uploaded`)
- `accepted_at`
- `accepted_ip`
- `accepted_user_agent`
- `approved_at`
- `approved_by`
- `revoked_at`
- `revocation_reason`
- timestamps

Keep historical authorizations instead of overwriting them.

### Principal reseller order snapshots

Add clearly named new-model fields or a versioned calculation snapshot to each payment-order type:

- pricing model
- creator terms version
- creator share basis points
- creator supply value
- TDH margin basis points
- TDH margin value
- buyer GST snapshot
- creator GST registration snapshot
- creator GSTIN snapshot, encrypted or access-controlled where appropriate
- creator state snapshot
- TDH tax-profile snapshot/version

### Creator settlement invoices

Suggested tables:

- `creator_settlement_documents`
- `creator_settlement_document_items`

They should link one finalized creator invoice/statement to all included immutable sale earnings.

## 10. Admin permissions and audit records

Add or extend permissions for:

- viewing invoice authorizations;
- reviewing invoice authorizations;
- updating principal-reseller settings;
- updating TDH tax settings;
- viewing creator settlement documents;
- approving creator settlement documents;
- regenerating a failed PDF without changing issued financial values; and
- revoking/invalidating authorization with a required reason.

Record all sensitive changes in an audit/event table.

## 11. Test-data and rollout strategy

TDH is still in test mode and test transactions have been reset. The old calculation can be replaced directly instead of maintaining two active pricing models.

Recommended rollout:

- [x] Add KYC invoice authorization.
- [x] Add principal-reseller admin settings.
- [x] Replace the existing design, folder and catalog calculations with one shared principal-reseller engine.
- [x] Add new Add Design pricing preview and listing terms.
- [x] Change buyer invoice issuer to TDH.
- [x] Add creator settlement invoice/statement generation.
- [ ] Add complete tests for the new model.
- [ ] Reconcile test-mode examples with the CA.
- [ ] Enable live payments only after the complete flow is verified.

Do not migrate or reuse reset test financial records. Once live payments begin, every financial record must keep its immutable calculation and tax snapshots.

## 12. Required test coverage

### KYC and authorization

- Non-GST creator does not see invoice authorization.
- GST creator cannot submit without agreement and signature.
- Drawn and uploaded signature paths both work.
- Authorization locks after approval.
- GSTIN change requires reauthorization.
- A creator cannot access another creator's signature or agreement.

### Listing and publishing

- Draft creation remains safe.
- Unverified KYC cannot publish.
- GST creator without active authorization cannot publish.
- Admin cannot bypass the creator authorization requirement.
- New price affects future orders only.

### Pricing and checkout

- Buyer GST applies whether creator is GST registered or not.
- TDH state is used for CGST/SGST versus IGST.
- Buyer GST never enters creator base earnings.
- Creator share plus TDH margin equals the base price.
- Referral rewards cannot exceed TDH margin.
- Design, folder and catalog calculations match.

### Documents and settlement

- Buyer invoice issuer is TDH.
- GST creator receives creator-to-TDH invoice.
- Non-GST creator receives settlement statement.
- Invoice numbering is unique per required series and financial year.
- Finalized documents are immutable and hash-verifiable.
- Refund/reversal behaviour creates proper adjustments without editing issued documents.

## 13. Locked business and tax baseline

Section A records the approved implementation baseline and is the source of truth for development. The team should not repeatedly request these decisions while implementing the plan.

If the CA later provides a different written instruction:

1. record the new decision and effective date in this document;
2. update configurable settings rather than rewriting historical snapshots;
3. apply it only to future transactions unless a lawful correction is specifically required; and
4. preserve the previous decision and affected invoice records in the audit history.

TDS, GST TCS and other income-tax/e-commerce reporting remain outside the first GST-only implementation. This deferred scope must not block development, but it must be reviewed separately before live payouts.

## Recommended first implementation milestone

The first milestone should contain only:

- [x] Creator invoice authorization database/API.
- [x] GST KYC UI for agreement, drawn/uploaded signature and admin review.
- [ ] Tests for authorization ownership, privacy, locking and reauthorization. (Ownership, privacy and locking are covered; full historical reauthorization remains.)

After that milestone is reviewed and approved, implement the principal-reseller settings and Add Design pricing changes.
