<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SellerKycDocument;
use App\Services\BuyerBillingService;
use App\Services\SellerKycService;
use App\Support\ApiResponse;
use App\Support\IndiaGstState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SellerKycController extends Controller
{
    public function __construct(private readonly SellerKycService $kyc, private readonly BuyerBillingService $gstinValidator) {}

    public function show(Request $request)
    {
        $profile = $this->kyc->profile($request->user())->load(['payoutAccount', 'documents']);

        return ApiResponse::data($this->payload($request, $profile));
    }

    public function update(Request $request)
    {
        $profile = $this->kyc->profile($request->user());
        if (in_array($profile->kyc_status, ['submitted', 'under_review', 'suspended'], true)) {
            throw ValidationException::withMessages(['kyc' => 'This KYC profile cannot be edited in its current status.']);
        }
        $strictIdentityValidation = (bool) config('designhub.seller_kyc_strict_identity_validation', false);
        $panRules = ['nullable', 'string', 'max:20'];
        $gstinRules = ['nullable', 'string', 'max:32'];
        if ($strictIdentityValidation) {
            $panRules[] = 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/';
            $gstinRules[] = 'size:15';
        }

        $validated = $request->validate([
            'sellerType' => ['required', Rule::in(['individual', 'sole_proprietor', 'partnership', 'llp', 'company', 'other'])],
            'legalName' => ['required', 'string', 'max:160'], 'businessName' => ['nullable', 'string', 'max:160'],
            'pan' => $panRules,
            'birthOrIncorporationDate' => ['required', 'date', 'before_or_equal:today'],
            'taxStateCode' => ['required', Rule::in(IndiaGstState::codes())], 'gstRegistered' => ['required', 'boolean'],
            'gstin' => $gstinRules, 'addressLine1' => ['required', 'string', 'max:255'],
            'addressLine2' => ['nullable', 'string', 'max:255'], 'city' => ['required', 'string', 'max:100'],
            'postalCode' => ['required', 'regex:/^[1-9][0-9]{5}$/'], 'accountHolderName' => ['required', 'string', 'max:160'],
            'accountNumber' => ['nullable', 'string', 'regex:/^[0-9]{6,20}$/'], 'ifsc' => ['nullable', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bankName' => ['nullable', 'string', 'max:160'], 'agreementAccepted' => ['required', 'accepted'],
        ]);
        $gstRegistered = (bool) $validated['gstRegistered'];
        $gstin = strtoupper((string) ($validated['gstin'] ?? ''));
        if ($gstRegistered && blank($gstin)) {
            throw ValidationException::withMessages(['gstin' => 'Enter a GSTIN for a GST-registered seller.']);
        }
        if ($strictIdentityValidation && $gstRegistered && (! $this->gstinValidator->isValidGstin($gstin) || ! str_starts_with($gstin, $validated['taxStateCode']))) {
            throw ValidationException::withMessages(['gstin' => 'Enter a valid GSTIN matching the selected state.']);
        }

        DB::transaction(function () use ($request, $profile, $validated, $gstRegistered, $gstin): void {
            $from = $profile->kyc_status;
            $updates = [
                'seller_type' => $validated['sellerType'], 'legal_name' => $validated['legalName'],
                'business_name' => $validated['businessName'] ?? null, 'birth_or_incorporation_date' => $validated['birthOrIncorporationDate'],
                'tax_state_code' => $validated['taxStateCode'], 'gst_registered' => $gstRegistered,
                'gstin' => $gstRegistered ? $gstin : null, 'gstin_verification_status' => $gstRegistered ? 'unverified' : 'not_provided',
                'address_encrypted' => ['addressLine1' => $validated['addressLine1'], 'addressLine2' => $validated['addressLine2'] ?? null, 'city' => $validated['city'], 'postalCode' => $validated['postalCode']],
                'kyc_status' => 'draft', 'review_note' => null, 'reviewed_by' => null,
                'kyc_section_reviews' => null,
                'kyc_submitted_at' => null, 'kyc_verified_at' => null, 'kyc_rejected_at' => null,
                'pan_verification_status' => 'unverified',
                'agreement_version' => config('designhub.seller_agreement_version', '2026-12-01'), 'agreement_accepted_at' => now(),
            ];
            if (filled($validated['pan'] ?? null)) {
                $updates['pan_encrypted'] = strtoupper($validated['pan']);
                $updates['pan_last_four'] = substr(strtoupper($validated['pan']), -4);
            }
            $profile->update($updates);
            $request->user()->update([
                'tax_state_code' => $validated['taxStateCode'],
                'gst_registered' => $gstRegistered,
                'gstin' => $gstRegistered ? $gstin : null,
            ]);
            $bank = $profile->payoutAccount()->firstOrCreate();
            $bankUpdates = ['account_holder_name' => $validated['accountHolderName'], 'bank_name' => $validated['bankName'] ?? null, 'verification_status' => 'unverified', 'verified_at' => null];
            if (filled($validated['accountNumber'] ?? null)) {
                $bankUpdates['account_number_encrypted'] = $validated['accountNumber'];
                $bankUpdates['account_number_last_four'] = substr($validated['accountNumber'], -4);
            }
            if (filled($validated['ifsc'] ?? null)) {
                $bankUpdates['ifsc_encrypted'] = strtoupper($validated['ifsc']);
            }
            $bank->update($bankUpdates);
            $profile->documents()->update(['verification_status' => 'pending']);
            $this->kyc->event($profile, $request->user(), 'draft_saved', $from, 'draft');
        });

        return $this->show($request);
    }

    public function uploadDocument(Request $request)
    {
        $profile = $this->kyc->profile($request->user());
        abort_if(in_array($profile->kyc_status, ['submitted', 'under_review', 'suspended'], true), 409, 'KYC documents cannot be changed now.');
        $validated = $request->validate([
            'documentType' => ['required', Rule::in(['pan_card', 'aadhaar_front', 'aadhaar_back', 'address_proof', 'bank_proof', 'business_registration', 'gst_certificate'])],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $file = $validated['file'];
        $binary = file_get_contents($file->getRealPath());
        $path = 'seller-kyc/'.$profile->user_id.'/'.Str::uuid().'.enc';
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($binary)));
        $existing = $profile->documents()->where('document_type', $validated['documentType'])->first();
        if ($existing) {
            Storage::disk($existing->private_disk)->delete($existing->encrypted_path);
        }
        $document = $profile->documents()->updateOrCreate(['document_type' => $validated['documentType']], [
            'private_disk' => 'local', 'encrypted_path' => $path, 'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(), 'size_bytes' => strlen($binary), 'sha256' => hash('sha256', $binary),
            'verification_status' => 'pending', 'uploaded_at' => now(),
        ]);
        $from = $profile->kyc_status;
        $profile->update(['kyc_status' => 'draft', 'review_note' => null, 'kyc_section_reviews' => null, 'reviewed_by' => null, 'kyc_submitted_at' => null, 'kyc_verified_at' => null, 'kyc_rejected_at' => null]);
        $profile->payoutAccount?->update(['verification_status' => 'unverified', 'verified_at' => null]);
        $this->kyc->event($profile, $request->user(), 'document_uploaded', $from, 'draft');

        return ApiResponse::data($this->documentPayload($document), status: 201, message: 'KYC document uploaded successfully.');
    }

    public function deleteDocument(Request $request, string $documentId)
    {
        $profile = $this->kyc->profile($request->user());
        abort_if(in_array($profile->kyc_status, ['submitted', 'under_review', 'suspended'], true), 409);
        $document = $profile->documents()->where('public_id', $documentId)->firstOrFail();
        Storage::disk($document->private_disk)->delete($document->encrypted_path);
        $document->delete();
        $from = $profile->kyc_status;
        $profile->update(['kyc_status' => 'draft', 'review_note' => null, 'kyc_section_reviews' => null, 'reviewed_by' => null, 'kyc_submitted_at' => null, 'kyc_verified_at' => null, 'kyc_rejected_at' => null]);
        $profile->payoutAccount?->update(['verification_status' => 'unverified', 'verified_at' => null]);
        $this->kyc->event($profile, $request->user(), 'document_removed', $from, 'draft');

        return ApiResponse::success('KYC document removed successfully.');
    }

    public function submit(Request $request)
    {
        $profile = $this->kyc->submit($request->user());

        return ApiResponse::data($this->payload($request, $profile->load(['payoutAccount', 'documents'])), message: 'KYC submitted for review.');
    }

    private function payload(Request $request, $profile): array
    {
        $address = $profile->address_encrypted ?? [];

        return [
            'status' => $profile->kyc_status, 'reviewNote' => $profile->review_note,
            'sectionReviews' => $this->sectionReviews($profile),
            'capabilities' => $this->kyc->capabilities($request->user()->load('sellerProfile.payoutAccount')),
            'sellerType' => $profile->seller_type, 'legalName' => $profile->legal_name, 'businessName' => $profile->business_name,
            'panMasked' => $profile->pan_last_four ? 'XXXXXX'.$profile->pan_last_four : null,
            'birthOrIncorporationDate' => $profile->birth_or_incorporation_date?->format('Y-m-d'),
            'taxStateCode' => $profile->tax_state_code, 'gstRegistered' => $profile->gst_registered, 'gstin' => $profile->gstin,
            'addressLine1' => $address['addressLine1'] ?? null, 'addressLine2' => $address['addressLine2'] ?? null,
            'city' => $address['city'] ?? null, 'postalCode' => $address['postalCode'] ?? null,
            'bank' => ['accountHolderName' => $profile->payoutAccount?->account_holder_name, 'accountNumberMasked' => $profile->payoutAccount?->account_number_last_four ? 'XXXX'.$profile->payoutAccount->account_number_last_four : null, 'ifscMasked' => $profile->payoutAccount?->ifsc_encrypted, 'bankName' => $profile->payoutAccount?->bank_name, 'verificationStatus' => $profile->payoutAccount?->verification_status ?? 'unverified'],
            'documents' => $profile->documents->map(fn ($document) => $this->documentPayload($document))->values(),
            'agreementAccepted' => filled($profile->agreement_accepted_at),
            'submittedAt' => $profile->kyc_submitted_at?->toIso8601String(), 'verifiedAt' => $profile->kyc_verified_at?->toIso8601String(),
        ];
    }

    private function documentPayload(SellerKycDocument $document): array
    {
        return ['id' => $document->public_id, 'type' => $document->document_type, 'name' => $document->original_name, 'mimeType' => $document->mime_type, 'sizeBytes' => $document->size_bytes, 'status' => $document->verification_status, 'uploadedAt' => $document->uploaded_at?->toIso8601String()];
    }

    private function sectionReviews($profile): array
    {
        $reviews = $profile->kyc_section_reviews ?? [];

        return collect(['identity', 'address', 'bank', 'gst'])->mapWithKeys(fn (string $section) => [$section => [
            'status' => $reviews[$section]['status'] ?? 'pending',
            'note' => $reviews[$section]['note'] ?? null,
            'reviewedAt' => $reviews[$section]['reviewedAt'] ?? null,
        ]])->all();
    }
}
