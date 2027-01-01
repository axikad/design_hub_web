<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CreatorInvoiceAuthorization;
use App\Models\SellerKycDocument;
use App\Models\SellerProfile;
use App\Services\SellerKycService;
use App\Services\BuyerBillingService;
use App\Services\SellerDeclarationService;
use App\Support\IndiaGstState;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SellerKycAdminController extends Controller
{
    public function __construct(private readonly SellerKycService $kyc) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'string', 'max:24']]);
        $profiles = SellerProfile::query()->with('user')->withCount([
            'documents',
            'payoutChangeRequests as pending_payout_changes_count' => fn ($query) => $query->where('status', 'pending'),
        ])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($nested) use ($search) {
                $nested->where('legal_name', 'like', "%{$search}%")->orWhere('business_name', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('mobile_number', 'like', "%{$search}%"));
            }))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('kyc_status', $status))
            ->latest('kyc_submitted_at')->latest('id')->paginate(20)->withQueryString()
            ->through(fn (SellerProfile $profile) => [
                'id' => $profile->id, 'seller' => ['id' => $profile->user?->public_id, 'name' => $profile->user?->name, 'mobile' => $profile->user?->phone_key],
                'legalName' => $profile->legal_name, 'businessName' => $profile->business_name, 'sellerType' => $profile->seller_type,
                'status' => $profile->kyc_status, 'documentsCount' => $profile->documents_count,
                'hasPendingPayoutChange' => $profile->pending_payout_changes_count > 0,
                'submittedAt' => $profile->kyc_submitted_at?->toIso8601String(), 'updatedAt' => $profile->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/seller-kyc/index', ['profiles' => $profiles, 'filters' => $filters, 'statusOptions' => $this->statuses()]);
    }

    public function show(SellerProfile $sellerKyc): Response
    {
        $sellerKyc->load([
            'user', 'payoutAccount', 'documents', 'events.actor', 'reviewer', 'currentInvoiceAuthorization.approver',
            'payoutChangeRequests' => fn ($query) => $query->whereIn('status', ['pending', 'approved'])->latest('id'),
        ]);
        $address = $sellerKyc->address_encrypted ?? [];
        $payoutChange = $sellerKyc->payoutChangeRequests->firstWhere('status', 'pending');
        $payoutHistory = $sellerKyc->payoutChangeRequests->where('status', 'approved')
            ->map(function ($change) {
                $previous = $change->previous_payout_record['account'] ?? null;
                if (! $previous) {
                    return null;
                }

                return [
                    'id' => $change->public_id,
                    'bankName' => $previous['bank_name'],
                    'lastFour' => $previous['account_number_last_four'],
                    'replacedAt' => $change->reviewed_at?->toIso8601String(),
                ];
            })->filter()->values();

        return Inertia::render('admin/seller-kyc/show', ['profile' => [
            'id' => $sellerKyc->id, 'status' => $sellerKyc->kyc_status, 'reviewNote' => $sellerKyc->review_note,
            'sectionReviews' => $this->sectionReviews($sellerKyc),
            'canCorrect' => request()->user()->hasPermission('seller_kyc.update')
                && in_array($sellerKyc->kyc_status, ['submitted', 'under_review', 'needs_action'], true),
            'states' => IndiaGstState::all(),
            'declaration' => SellerDeclarationService::details($sellerKyc, true) + [
                'resetToken' => request()->user()->hasPermission('seller_kyc.update')
                    ? SellerDeclarationService::resetToken($sellerKyc) : null,
            ],
            'seller' => ['id' => $sellerKyc->user?->public_id, 'name' => $sellerKyc->user?->name, 'email' => $sellerKyc->user?->email, 'mobile' => $sellerKyc->user?->phone_key],
            'sellerType' => $sellerKyc->seller_type, 'legalName' => $sellerKyc->legal_name, 'businessName' => $sellerKyc->business_name,
            'pan' => $sellerKyc->pan_encrypted, 'birthOrIncorporationDate' => $sellerKyc->birth_or_incorporation_date?->format('Y-m-d'),
            'taxStateCode' => $sellerKyc->tax_state_code, 'gstRegistered' => $sellerKyc->gst_registered, 'gstin' => $sellerKyc->gstin,
            'invoiceAuthorization' => $this->invoiceAuthorizationPayload($sellerKyc),
            'address' => $address,
            'bank' => ['accountHolderName' => $sellerKyc->payoutAccount?->account_holder_name, 'accountNumber' => $sellerKyc->payoutAccount?->account_number_encrypted, 'ifsc' => $sellerKyc->payoutAccount?->ifsc_encrypted, 'bankName' => $sellerKyc->payoutAccount?->bank_name, 'upiId' => $sellerKyc->payoutAccount?->upi_id_encrypted, 'status' => $sellerKyc->payoutAccount?->verification_status],
            'payoutHistory' => $payoutHistory,
            'payoutChangeRequest' => $payoutChange ? [
                'id' => $payoutChange->public_id,
                'status' => $payoutChange->status,
                'accountHolderName' => $payoutChange->account_holder_name,
                'accountNumber' => $payoutChange->account_number_encrypted,
                'ifsc' => $payoutChange->ifsc_encrypted,
                'bankName' => $payoutChange->bank_name,
                'upiId' => $payoutChange->upi_id_encrypted,
                'proofName' => $payoutChange->original_name,
                'proofMimeType' => $payoutChange->mime_type,
                'submittedAt' => $payoutChange->submitted_at?->toIso8601String(),
            ] : null,
            'documents' => $sellerKyc->documents->map(fn ($document) => [
                'id' => $document->public_id,
                'type' => $document->document_type,
                'name' => $document->original_name,
                'mimeType' => $document->mime_type,
                'sizeBytes' => $document->size_bytes,
                'status' => $document->verification_status,
                'uploadedAt' => $document->uploaded_at?->toIso8601String(),
            ]),
            'events' => $sellerKyc->events->map(fn ($event) => ['id' => $event->id, 'type' => $event->event_type, 'from' => $event->from_status, 'to' => $event->to_status, 'note' => $event->note, 'actor' => $event->actor?->name, 'createdAt' => $event->created_at?->toIso8601String()]),
            'submittedAt' => $sellerKyc->kyc_submitted_at?->toIso8601String(), 'verifiedAt' => $sellerKyc->kyc_verified_at?->toIso8601String(),
        ], 'statusOptions' => ['verified', 'needs_action', 'rejected', 'suspended']]);
    }

    public function review(Request $request, SellerProfile $sellerKyc): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::in(['verified', 'needs_action', 'rejected', 'suspended'])], 'note' => ['nullable', 'string', 'max:2000']]);
        if (in_array($validated['status'], ['needs_action', 'rejected', 'suspended'], true) && blank($validated['note'] ?? null)) {
            return back()->withErrors(['note' => 'Add a clear note for this decision.']);
        }
        DB::transaction(function () use ($request, $sellerKyc, $validated): void {
            $sellerKyc = SellerProfile::query()->lockForUpdate()->findOrFail($sellerKyc->id);
            $from = $sellerKyc->kyc_status;
            $status = $validated['status'];
            if ($status === 'verified' && $from !== 'verified') {
                $incomplete = collect($this->sectionReviews($sellerKyc))->contains(fn (array $review) => $review['status'] !== 'approved');
                if ($incomplete || ! $sellerKyc->hasSignedDeclaration()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'status' => 'Approve every KYC section before verifying the seller.',
                    ]);
                }
            }
            $sellerKyc->update([
                'kyc_status' => $status, 'review_note' => $validated['note'] ?? null, 'reviewed_by' => $request->user()->id,
                'kyc_verified_at' => $status === 'verified' ? now() : null,
                'kyc_rejected_at' => $status === 'rejected' ? now() : null,
                'pan_verification_status' => $status === 'verified' ? 'verified' : $sellerKyc->pan_verification_status,
                'gstin_verification_status' => $status === 'verified' && $sellerKyc->gst_registered ? 'verified' : $sellerKyc->gstin_verification_status,
            ]);
            if ($status === 'verified') {
                $sellerKyc->payoutAccount?->update(['verification_status' => 'verified', 'verified_at' => now()]);
                $sellerKyc->documents()->update(['verification_status' => 'verified']);
            }
            $this->kyc->event($sellerKyc, $request->user(), 'admin_review', $from, $status, $validated['note'] ?? null);
        });

        return back()->with('success', 'Seller KYC status updated.');
    }

    public function correctSection(Request $request, SellerProfile $sellerKyc, string $section, BuyerBillingService $billing): RedirectResponse
    {
        $rules = match ($section) {
            'identity' => [
                'sellerType' => ['required', Rule::in(['individual', 'sole_proprietor', 'partnership', 'llp', 'company', 'other'])],
                'legalName' => ['required', 'string', 'max:160'],
                'businessName' => ['nullable', 'string', 'max:160'],
                'pan' => ['required', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
                'birthOrIncorporationDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            ],
            'address' => [
                'addressLine1' => ['required', 'string', 'max:255'],
                'addressLine2' => ['nullable', 'string', 'max:255'],
                'city' => ['required', 'string', 'max:100'],
                'taxStateCode' => ['required', Rule::in(IndiaGstState::codes())],
                'postalCode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
            ],
            'bank' => [
                'accountHolderName' => ['required', 'string', 'max:160'],
                'accountNumber' => ['required', 'regex:/^[0-9]{6,20}$/'],
                'confirmAccountNumber' => ['required', 'same:accountNumber'],
                'ifsc' => ['required', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
                'bankName' => ['nullable', 'string', 'max:160'],
                'upiId' => ['nullable', 'string', 'max:160', 'regex:/^[A-Za-z0-9._-]{2,100}@[A-Za-z0-9.-]{2,64}$/'],
            ],
            'gst' => ['gstin' => ['required', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/']],
        };
        $data = $request->validate($rules);

        DB::transaction(function () use ($sellerKyc, $section, $data, $request, $billing) {
            $profile = SellerProfile::query()->lockForUpdate()->findOrFail($sellerKyc->id);
            if (! in_array($profile->kyc_status, ['submitted', 'under_review', 'needs_action'], true)
                || $this->sectionReviews($profile)[$section]['status'] !== 'pending') {
                throw ValidationException::withMessages(['section' => 'Only pending sections can be edited. Refresh this record.']);
            }
            $updates = match ($section) {
                'identity' => [
                    'seller_type' => $data['sellerType'], 'legal_name' => $data['legalName'],
                    'business_name' => $data['businessName'] ?? null,
                    'birth_or_incorporation_date' => $data['birthOrIncorporationDate'],
                    'pan_encrypted' => $data['pan'], 'pan_last_four' => substr($data['pan'], -4),
                    'pan_verification_status' => 'unverified',
                ],
                'address' => [
                    'tax_state_code' => $data['taxStateCode'],
                    'address_encrypted' => [
                        'addressLine1' => $data['addressLine1'], 'addressLine2' => $data['addressLine2'] ?? null,
                        'city' => $data['city'], 'postalCode' => $data['postalCode'],
                    ],
                ],
                'gst' => ['gstin' => $data['gstin'], 'gstin_verification_status' => 'unverified'],
                'bank' => [],
            };
            if ($section === 'gst' && ! $profile->gst_registered) {
                throw ValidationException::withMessages(['section' => 'The seller must declare GST registration first.']);
            }
            if ($section === 'gst' && config('designhub.seller_kyc_strict_identity_validation', false)
                && (! $billing->isValidGstin($data['gstin']) || ! str_starts_with($data['gstin'], (string) $profile->tax_state_code))) {
                throw ValidationException::withMessages(['gstin' => 'Enter a valid GSTIN matching the selected state.']);
            }
            if ($profile->gst_registered && $section !== 'bank') {
                $signed = $profile->currentInvoiceAuthorization()->first();
                if ($signed?->hasSignature() && (
                    ($updates['legal_name'] ?? $profile->legal_name) !== $profile->legal_name
                    || (array_key_exists('business_name', $updates) && $updates['business_name'] !== $profile->business_name)
                    || ($updates['tax_state_code'] ?? $profile->tax_state_code) !== $profile->tax_state_code
                    || ($updates['gstin'] ?? $profile->gstin) !== $profile->gstin
                )) {
                    throw ValidationException::withMessages(['section' => 'Request a correction from the seller so they can sign the updated GST authorization.']);
                }
            }
            if ($section === 'bank') {
                $bank = $profile->payoutAccount()->lockForUpdate()->first();
                if ($bank?->verification_status === 'verified' || $profile->payoutChangeRequests()->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages(['section' => 'Use the payout change review for this bank account.']);
                }
                $profile->payoutAccount()->updateOrCreate([], [
                    'account_holder_name' => $data['accountHolderName'], 'bank_name' => $data['bankName'] ?? null,
                    'account_number_encrypted' => $data['accountNumber'], 'account_number_last_four' => substr($data['accountNumber'], -4),
                    'ifsc_encrypted' => $data['ifsc'], 'upi_id_encrypted' => $data['upiId'] ?? null,
                    'verification_status' => 'unverified', 'verified_at' => null, 'provider_reference' => null,
                ]);
            } else {
                $profile->update($updates);
                if ($section === 'address' || $section === 'gst') {
                    $profile->user->update($section === 'address' ? ['tax_state_code' => $data['taxStateCode']] : ['gstin' => $data['gstin']]);
                }
            }
            $this->kyc->event($profile, $request->user(), "section_{$section}_corrected", 'pending', 'pending');
        });

        return back()->with('success', 'Details saved. Review and approve this section separately.');
    }

    public function reviewSection(Request $request, SellerProfile $sellerKyc, string $section): RedirectResponse
    {
        abort_unless(in_array($section, ['identity', 'address', 'bank', 'gst', 'declaration'], true), 404);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'needs_action'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($validated['status'] === 'needs_action' && blank($validated['note'] ?? null)) {
            return back()->withErrors(['note' => 'Add a note explaining what the seller must correct.']);
        }
        if ($section === 'gst' && $sellerKyc->gst_registered && $validated['status'] === 'approved') {
            $authorization = $sellerKyc->currentInvoiceAuthorization()->first();
            if (! $authorization?->hasSignature() || blank($authorization->accepted_at)) {
                return back()->withErrors(['gst' => 'The creator must accept the invoice authorization and provide a signature before GST approval.']);
            }
        }

        DB::transaction(function () use ($request, $sellerKyc, $section, $validated): void {
            $sellerKyc = SellerProfile::query()->lockForUpdate()->findOrFail($sellerKyc->id);
            if ($section === 'declaration') {
                abort_if($sellerKyc->kyc_status === 'verified', 409, 'Verified sellers sign without another review.');
                if ($validated['status'] === 'approved' && ! $sellerKyc->hasSignedDeclaration()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['declaration' => 'A signed declaration is required.']);
                }
            }
            $reviews = $sellerKyc->kyc_section_reviews ?? [];
            $previousStatus = $reviews[$section]['status'] ?? null;
            $reviews[$section] = [
                'status' => $validated['status'],
                'note' => $validated['note'] ?? null,
                'reviewedBy' => $request->user()->id,
                'reviewedAt' => now()->toIso8601String(),
            ];
            $updates = ['kyc_section_reviews' => $reviews, 'reviewed_by' => $request->user()->id];
            if ($validated['status'] === 'needs_action') {
                $updates += ['kyc_status' => 'needs_action', 'review_note' => $validated['note']];
            }
            $sellerKyc->update($updates);

            $documentTypes = match ($section) {
                'identity' => ['pan_card', 'business_registration'],
                'address' => ['aadhaar_front', 'aadhaar_back'],
                'bank' => ['bank_proof'],
                'gst' => ['gst_certificate'],
                'declaration' => [],
            };
            $sellerKyc->documents()->whereIn('document_type', $documentTypes)->update([
                'verification_status' => $validated['status'] === 'approved' ? 'verified' : $validated['status'],
            ]);
            if ($section === 'gst' && $sellerKyc->gst_registered) {
                $authorization = $sellerKyc->currentInvoiceAuthorization()->first();
                $authorization?->update(match ($validated['status']) {
                    'approved' => ['status' => 'approved', 'approved_at' => now(), 'approved_by' => $request->user()->id],
                    'needs_action' => ['status' => 'needs_correction', 'approved_at' => null, 'approved_by' => null],
                    default => ['status' => 'under_review', 'approved_at' => null, 'approved_by' => null],
                });
            }
            $this->kyc->event($sellerKyc, $request->user(), "section_{$section}_review", $previousStatus, $validated['status'], $validated['note'] ?? null);
        });

        return back()->with('success', ucfirst($section).' section review saved.');
    }

    public function resetDeclaration(Request $request, SellerProfile $sellerKyc, SellerDeclarationService $declarations): RedirectResponse
    {
        $validated = $request->validate(['resetToken' => ['required', 'string', 'size:64']]);
        $declarations->reset($sellerKyc, $request->user(), $validated['resetToken']);

        return back()->with('success', 'Seller declaration reset. The seller must sign again before adding designs.');
    }

    public function previewDeclaration(SellerProfile $sellerKyc, SellerDeclarationService $declarations): HttpResponse
    {
        return $declarations->preview($sellerKyc);
    }

    public function downloadDocument(SellerKycDocument $document): StreamedResponse
    {
        $binary = $this->documentContents($document);

        return response()->streamDownload(static fn () => print $binary, $document->original_name, ['Content-Type' => $document->mime_type, 'Cache-Control' => 'private, no-store']);
    }

    public function previewDocument(SellerKycDocument $document): HttpResponse
    {
        abort_unless(in_array($document->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);
        $binary = $this->documentContents($document);

        return response($binary, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $document->original_name, 'kyc-document'),
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function previewInvoiceAuthorizationSignature(SellerProfile $sellerKyc): HttpResponse
    {
        $authorization = $sellerKyc->currentInvoiceAuthorization()->first();
        abort_unless($authorization?->hasSignature(), 404);
        abort_unless(in_array($authorization->signature_mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 415);
        $binary = $this->signatureContents($authorization);

        return response($binary, 200, [
            'Content-Type' => $authorization->signature_mime_type,
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $authorization->signature_original_name ?: 'creator-signature', 'creator-signature'),
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function documentContents(SellerKycDocument $document): string
    {
        abort_unless(Storage::disk($document->private_disk)->exists($document->encrypted_path), 404);
        $encrypted = Storage::disk($document->private_disk)->get($document->encrypted_path);
        $binary = base64_decode(Crypt::decryptString($encrypted), true);
        abort_if($binary === false || ! hash_equals($document->sha256, hash('sha256', $binary)), 409, 'Document integrity check failed.');

        return $binary;
    }

    private function signatureContents(CreatorInvoiceAuthorization $authorization): string
    {
        abort_unless(Storage::disk($authorization->signature_disk)->exists($authorization->signature_path), 404);
        $encrypted = Storage::disk($authorization->signature_disk)->get($authorization->signature_path);
        $binary = base64_decode(Crypt::decryptString($encrypted), true);
        abort_if($binary === false || ! hash_equals($authorization->signature_sha256, hash('sha256', $binary)), 409, 'Signature integrity check failed.');

        return $binary;
    }

    private function invoiceAuthorizationPayload(SellerProfile $profile): array
    {
        $authorization = $profile->currentInvoiceAuthorization;

        return [
            'required' => (bool) $profile->gst_registered,
            'id' => $authorization?->public_id,
            'status' => $authorization?->status ?? 'not_started',
            'agreementVersion' => $authorization?->agreement_version,
            'agreementText' => $authorization?->agreement_text_snapshot,
            'acceptedAt' => $authorization?->accepted_at?->toIso8601String(),
            'signatureSource' => $authorization?->signature_source,
            'signatureName' => $authorization?->signature_original_name,
            'signatureMimeType' => $authorization?->signature_mime_type,
            'signatureUrl' => $authorization?->hasSignature() ? route('admin.seller-kyc.invoice-authorization.signature', $profile) : null,
            'approvedAt' => $authorization?->approved_at?->toIso8601String(),
            'approvedBy' => $authorization?->approver?->name,
        ];
    }

    private function statuses(): array
    {
        return ['not_started', 'draft', 'under_review', 'needs_action', 'verified', 'rejected', 'suspended'];
    }

    private function sectionReviews(SellerProfile $profile): array
    {
        $reviews = $profile->kyc_section_reviews ?? [];

        return collect(['identity', 'address', 'bank', 'gst', 'declaration'])->mapWithKeys(fn (string $section) => [$section => [
            'status' => $reviews[$section]['status'] ?? 'pending',
            'note' => $reviews[$section]['note'] ?? null,
            'reviewedAt' => $reviews[$section]['reviewedAt'] ?? null,
        ]])->all();
    }
}
