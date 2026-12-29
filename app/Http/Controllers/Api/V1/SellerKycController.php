<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CreatorInvoiceAuthorization;
use App\Models\SellerKycDocument;
use App\Models\SellerProfile;
use App\Services\BuyerBillingService;
use App\Services\SellerKycService;
use App\Services\SellerDeclarationService;
use App\Support\ApiResponse;
use App\Support\CreatorInvoiceAuthorizationTerms;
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
        $profile = $this->kyc->profile($request->user())->load(['payoutAccount', 'documents', 'currentInvoiceAuthorization']);

        return ApiResponse::data($this->payload($request, $profile));
    }

    public function update(Request $request)
    {
        $profile = $this->kyc->profile($request->user());
        if (in_array($profile->kyc_status, ['submitted', 'under_review', 'suspended', 'verified'], true)) {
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
            'accountNumber' => ['nullable', 'string', 'regex:/^[0-9]{6,20}$/'],
            'confirmAccountNumber' => ['nullable', 'required_with:accountNumber', 'string', 'same:accountNumber'],
            'ifsc' => ['nullable', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bankName' => ['nullable', 'string', 'max:160'],
            'upiId' => ['nullable', 'string', 'max:160', 'regex:/^[A-Za-z0-9._-]{2,100}@[A-Za-z0-9.-]{2,64}$/'],
            'agreementAccepted' => ['required', 'accepted'],
        ], $this->payoutValidationMessages());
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
            if (array_key_exists('upiId', $validated)) {
                $bankUpdates['upi_id_encrypted'] = filled($validated['upiId']) ? trim($validated['upiId']) : null;
            }
            $bank->update($bankUpdates);
            $profile->documents()->update(['verification_status' => 'pending']);
            $this->kyc->event($profile, $request->user(), 'draft_saved', $from, 'draft');
        });

        return $this->show($request);
    }

    public function updateSection(Request $request, string $section)
    {
        abort_unless(in_array($section, ['identity', 'address', 'bank', 'gst'], true), 404);

        $profile = $this->kyc->profile($request->user())->load(['payoutAccount', 'documents', 'currentInvoiceAuthorization']);
        $this->ensureSectionEditable($profile, $section);
        $strictIdentityValidation = (bool) config('designhub.seller_kyc_strict_identity_validation', false);

        $validated = match ($section) {
            'identity' => $request->validate([
                'sellerType' => ['required', Rule::in(['individual', 'sole_proprietor', 'partnership', 'llp', 'company', 'other'])],
                'legalName' => ['required', 'string', 'max:160'],
                'businessName' => ['nullable', 'string', 'max:160'],
                'pan' => array_values(array_filter([
                    'nullable', 'string', 'max:20',
                    $strictIdentityValidation ? 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/' : null,
                ])),
                'birthOrIncorporationDate' => ['required', 'date', 'before_or_equal:today'],
            ]),
            'address' => $request->validate([
                'taxStateCode' => ['required', Rule::in(IndiaGstState::codes())],
                'addressLine1' => ['required', 'string', 'max:255'],
                'addressLine2' => ['nullable', 'string', 'max:255'],
                'city' => ['required', 'string', 'max:100'],
                'postalCode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
            ]),
            'bank' => $request->validate([
                'accountHolderName' => ['required', 'string', 'max:160'],
                'accountNumber' => ['nullable', 'string', 'regex:/^[0-9]{6,20}$/'],
                'confirmAccountNumber' => ['nullable', 'required_with:accountNumber', 'string', 'same:accountNumber'],
                'ifsc' => ['nullable', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
                'bankName' => ['nullable', 'string', 'max:160'],
                'upiId' => ['nullable', 'string', 'max:160', 'regex:/^[A-Za-z0-9._-]{2,100}@[A-Za-z0-9.-]{2,64}$/'],
            ], $this->payoutValidationMessages()),
            'gst' => $request->validate([
                'gstRegistered' => ['required', 'boolean'],
                'gstin' => array_values(array_filter([
                    'nullable', 'string', 'max:32',
                    $strictIdentityValidation ? 'size:15' : null,
                ])),
                'agreementAccepted' => ['required', 'accepted'],
                'invoiceAuthorizationAccepted' => ['nullable', 'boolean'],
            ]),
        };

        $this->validateSectionCompletion($profile, $section, $validated, $strictIdentityValidation);

        DB::transaction(function () use ($request, $profile, $section, $validated): void {
            $from = $profile->kyc_status;
            $reviews = $profile->kyc_section_reviews ?? [];
            unset($reviews[$section]);
            $draftUpdates = [
                'kyc_status' => 'draft',
                'review_note' => null,
                'reviewed_by' => null,
                'kyc_section_reviews' => $reviews === [] ? null : $reviews,
                'kyc_submitted_at' => null,
                'kyc_verified_at' => null,
                'kyc_rejected_at' => null,
            ];

            if ($section === 'identity') {
                $updates = $draftUpdates + [
                    'seller_type' => $validated['sellerType'],
                    'legal_name' => $validated['legalName'],
                    'business_name' => $validated['businessName'] ?? null,
                    'birth_or_incorporation_date' => $validated['birthOrIncorporationDate'],
                    'pan_verification_status' => 'unverified',
                ];
                if (filled($validated['pan'] ?? null)) {
                    $pan = strtoupper($validated['pan']);
                    $updates += ['pan_encrypted' => $pan, 'pan_last_four' => substr($pan, -4)];
                }
                $profile->update($updates);
            } elseif ($section === 'address') {
                $profile->update($draftUpdates + [
                    'tax_state_code' => $validated['taxStateCode'],
                    'address_encrypted' => [
                        'addressLine1' => $validated['addressLine1'],
                        'addressLine2' => $validated['addressLine2'] ?? null,
                        'city' => $validated['city'],
                        'postalCode' => $validated['postalCode'],
                    ],
                ]);
                $request->user()->update(['tax_state_code' => $validated['taxStateCode']]);
            } elseif ($section === 'bank') {
                $profile->update($draftUpdates);
                $bank = $profile->payoutAccount()->firstOrCreate();
                $bankUpdates = [
                    'account_holder_name' => $validated['accountHolderName'],
                    'bank_name' => $validated['bankName'] ?? null,
                    'verification_status' => 'unverified',
                    'verified_at' => null,
                ];
                if (filled($validated['accountNumber'] ?? null)) {
                    $bankUpdates += [
                        'account_number_encrypted' => $validated['accountNumber'],
                        'account_number_last_four' => substr($validated['accountNumber'], -4),
                    ];
                }
                if (filled($validated['ifsc'] ?? null)) {
                    $bankUpdates['ifsc_encrypted'] = strtoupper($validated['ifsc']);
                }
                if (array_key_exists('upiId', $validated)) {
                    $bankUpdates['upi_id_encrypted'] = filled($validated['upiId']) ? trim($validated['upiId']) : null;
                }
                $bank->update($bankUpdates);
            } else {
                $gstRegistered = (bool) $validated['gstRegistered'];
                $gstin = strtoupper((string) ($validated['gstin'] ?? ''));
                $profile->update($draftUpdates + [
                    'gst_registered' => $gstRegistered,
                    'gstin' => $gstRegistered ? $gstin : null,
                    'gstin_verification_status' => $gstRegistered ? 'unverified' : 'not_provided',
                    'agreement_version' => config('designhub.seller_agreement_version', '2026-12-01'),
                    'agreement_accepted_at' => now(),
                ]);
                $request->user()->update([
                    'gst_registered' => $gstRegistered,
                    'gstin' => $gstRegistered ? $gstin : null,
                ]);

                $authorization = $profile->currentInvoiceAuthorization()->first();
                if ($gstRegistered) {
                    $snapshot = CreatorInvoiceAuthorizationTerms::snapshot();
                    if (! $authorization || $authorization->status === 'revoked') {
                        $authorization = $profile->invoiceAuthorizations()->create([
                            'status' => 'draft',
                            'agreement_version' => $snapshot['version'],
                            'agreement_text_snapshot' => $snapshot['text'],
                            'agreement_sha256' => $snapshot['sha256'],
                        ]);
                    }
                    $authorization->update([
                        'status' => 'draft',
                        'agreement_version' => $snapshot['version'],
                        'agreement_text_snapshot' => $snapshot['text'],
                        'agreement_sha256' => $snapshot['sha256'],
                        'gst_snapshot_encrypted' => [
                            'gstin' => $gstin,
                            'legalName' => $profile->legal_name,
                            'businessName' => $profile->business_name,
                            'taxStateCode' => $profile->tax_state_code,
                        ],
                        'accepted_at' => now(),
                        'accepted_ip' => $request->ip(),
                        'accepted_user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
                        'approved_at' => null,
                        'approved_by' => null,
                        'revoked_at' => null,
                        'revocation_reason' => null,
                    ]);
                } elseif (! $gstRegistered && $authorization && $authorization->status !== 'revoked') {
                    $authorization->update([
                        'status' => 'revoked',
                        'revoked_at' => now(),
                        'revocation_reason' => 'Seller changed GST registration status to not registered.',
                    ]);
                }
            }

            $profile->documents()->whereIn('document_type', $this->documentTypesForSection($section))
                ->update(['verification_status' => 'pending']);
            $this->kyc->event($profile, $request->user(), "section_{$section}_saved", $from, 'draft');
        });

        $profile = $profile->refresh()->load(['payoutAccount', 'documents', 'currentInvoiceAuthorization']);
        $payload = $this->payload($request, $profile);
        $payload['savedSection'] = $section;
        $payload['nextSection'] = $this->nextSection($section);

        return ApiResponse::data($payload, message: ucfirst($section).' verification saved successfully.');
    }

    public function uploadDocument(Request $request)
    {
        $profile = $this->kyc->profile($request->user());
        $validated = $request->validate([
            'documentType' => ['required', Rule::in(['pan_card', 'aadhaar_front', 'aadhaar_back', 'address_proof', 'bank_proof', 'business_registration', 'gst_certificate'])],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $section = $this->sectionForDocumentType($validated['documentType']);
        $this->ensureSectionEditable($profile, $section);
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
        $reviews = $profile->kyc_section_reviews ?? [];
        unset($reviews[$section]);
        $profile->update(['kyc_status' => 'draft', 'review_note' => null, 'kyc_section_reviews' => $reviews === [] ? null : $reviews, 'reviewed_by' => null, 'kyc_submitted_at' => null, 'kyc_verified_at' => null, 'kyc_rejected_at' => null]);
        $profile->payoutAccount?->update(['verification_status' => 'unverified', 'verified_at' => null]);
        $this->kyc->event($profile, $request->user(), 'document_uploaded', $from, 'draft');

        return ApiResponse::data($this->documentPayload($document), status: 201, message: 'KYC document uploaded successfully.');
    }

    public function deleteDocument(Request $request, string $documentId)
    {
        $profile = $this->kyc->profile($request->user());
        $document = $profile->documents()->where('public_id', $documentId)->firstOrFail();
        $section = $this->sectionForDocumentType($document->document_type);
        $this->ensureSectionEditable($profile, $section);
        Storage::disk($document->private_disk)->delete($document->encrypted_path);
        $document->delete();
        $from = $profile->kyc_status;
        $reviews = $profile->kyc_section_reviews ?? [];
        unset($reviews[$section]);
        $profile->update(['kyc_status' => 'draft', 'review_note' => null, 'kyc_section_reviews' => $reviews === [] ? null : $reviews, 'reviewed_by' => null, 'kyc_submitted_at' => null, 'kyc_verified_at' => null, 'kyc_rejected_at' => null]);
        $profile->payoutAccount?->update(['verification_status' => 'unverified', 'verified_at' => null]);
        $this->kyc->event($profile, $request->user(), 'document_removed', $from, 'draft');

        return ApiResponse::success('KYC document removed successfully.');
    }

    public function previewDocument(Request $request, string $documentId)
    {
        $profile = $this->kyc->profile($request->user());
        $document = $profile->documents()->where('public_id', $documentId)->firstOrFail();
        abort_unless(in_array($document->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);
        abort_unless(Storage::disk($document->private_disk)->exists($document->encrypted_path), 404);

        $encrypted = Storage::disk($document->private_disk)->get($document->encrypted_path);
        $binary = base64_decode(Crypt::decryptString($encrypted), true);
        abort_if($binary === false || ! hash_equals($document->sha256, hash('sha256', $binary)), 409, 'Document integrity check failed.');

        return response($binary, 200, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadInvoiceAuthorizationSignature(Request $request)
    {
        $profile = $this->kyc->profile($request->user())->load('currentInvoiceAuthorization');
        $this->ensureSectionEditable($profile, 'gst');
        $validated = $request->validate([
            'source' => ['required', Rule::in(['drawn', 'uploaded'])],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $file = $validated['file'];
        $binary = file_get_contents($file->getRealPath());
        abort_if($binary === false, 422, 'The signature image could not be read.');

        $path = 'seller-kyc/'.$profile->user_id.'/invoice-authorizations/'.Str::uuid().'.enc';
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($binary)));
        $authorization = $profile->currentInvoiceAuthorization;
        if (! $authorization || in_array($authorization->status, ['approved', 'revoked'], true)) {
            $snapshot = CreatorInvoiceAuthorizationTerms::snapshot();
            $authorization = $profile->invoiceAuthorizations()->create([
                'status' => 'draft',
                'agreement_version' => $snapshot['version'],
                'agreement_text_snapshot' => $snapshot['text'],
                'agreement_sha256' => $snapshot['sha256'],
            ]);
        }
        if ($authorization->signature_path) {
            Storage::disk($authorization->signature_disk)->delete($authorization->signature_path);
        }
        $authorization->update([
            'status' => 'draft',
            'signature_disk' => 'local',
            'signature_path' => $path,
            'signature_original_name' => $file->getClientOriginalName(),
            'signature_mime_type' => $file->getMimeType(),
            'signature_size_bytes' => strlen($binary),
            'signature_sha256' => hash('sha256', $binary),
            'signature_source' => $validated['source'],
            'accepted_at' => null,
            'approved_at' => null,
            'approved_by' => null,
        ]);
        $this->resetSectionToDraft($request, $profile, 'gst', 'invoice_authorization_signature_uploaded');

        return ApiResponse::data($this->invoiceAuthorizationPayload($authorization->refresh(), true), status: 201, message: 'Signature saved successfully.');
    }

    public function previewInvoiceAuthorizationSignature(Request $request)
    {
        $profile = $this->kyc->profile($request->user())->load('currentInvoiceAuthorization');
        $authorization = $profile->currentInvoiceAuthorization;
        abort_unless($authorization?->hasSignature(), 404);

        return $this->signatureResponse($authorization);
    }

    public function deleteInvoiceAuthorizationSignature(Request $request)
    {
        $profile = $this->kyc->profile($request->user())->load('currentInvoiceAuthorization');
        $this->ensureSectionEditable($profile, 'gst');
        $authorization = $profile->currentInvoiceAuthorization;
        abort_unless($authorization?->hasSignature(), 404);
        Storage::disk($authorization->signature_disk)->delete($authorization->signature_path);
        $authorization->update([
            'signature_path' => null, 'signature_original_name' => null, 'signature_mime_type' => null,
            'signature_size_bytes' => null, 'signature_sha256' => null, 'signature_source' => null,
            'accepted_at' => null, 'accepted_ip' => null, 'accepted_user_agent' => null,
        ]);
        $this->resetSectionToDraft($request, $profile, 'gst', 'invoice_authorization_signature_removed');

        return ApiResponse::success('Signature removed successfully.');
    }

    public function signDeclaration(Request $request, SellerDeclarationService $declarations)
    {
        $profile = $this->kyc->profile($request->user());
        $declarations->sign($profile, $request);
        $profile->refresh()->load(['payoutAccount', 'documents', 'currentInvoiceAuthorization']);

        return ApiResponse::data($this->payload($request, $profile), message: 'Seller declaration signed.');
    }

    public function previewDeclaration(Request $request, SellerDeclarationService $declarations)
    {
        return $declarations->preview($this->kyc->profile($request->user()));
    }

    public function submit(Request $request)
    {
        $profile = $this->kyc->submit($request->user());

        return ApiResponse::data($this->payload($request, $profile->load(['payoutAccount', 'documents', 'currentInvoiceAuthorization'])), message: 'KYC submitted for review.');
    }

    private function payload(Request $request, $profile): array
    {
        $address = $profile->address_encrypted ?? [];
        $sections = $this->sectionsPayload($profile);

        return [
            'status' => $profile->kyc_status, 'reviewNote' => $profile->review_note,
            'sectionReviews' => $this->sectionReviews($profile),
            'sections' => $sections,
            'declaration' => SellerDeclarationService::details($profile),
            'activeSection' => collect($sections)->first(
                fn (array $section) => in_array($section['status'], ['incomplete', 'needs_action'], true)
            )['key'] ?? null,
            'capabilities' => $this->kyc->capabilities($request->user()->load('sellerProfile.payoutAccount')),
            'sellerType' => $profile->seller_type, 'legalName' => $profile->legal_name, 'businessName' => $profile->business_name,
            'panMasked' => $profile->pan_last_four ? 'XXXXXX'.$profile->pan_last_four : null,
            'birthOrIncorporationDate' => $profile->birth_or_incorporation_date?->format('Y-m-d'),
            'taxStateCode' => $profile->tax_state_code, 'gstRegistered' => $profile->gst_registered, 'gstin' => $profile->gstin,
            'addressLine1' => $address['addressLine1'] ?? null, 'addressLine2' => $address['addressLine2'] ?? null,
            'city' => $address['city'] ?? null, 'postalCode' => $address['postalCode'] ?? null,
            'bank' => ['accountHolderName' => $profile->payoutAccount?->account_holder_name, 'accountNumberMasked' => $profile->payoutAccount?->account_number_last_four ? 'XXXX'.$profile->payoutAccount->account_number_last_four : null, 'ifscMasked' => $profile->payoutAccount?->ifsc_encrypted, 'bankName' => $profile->payoutAccount?->bank_name, 'upiId' => $profile->payoutAccount?->upi_id_encrypted, 'verificationStatus' => $profile->payoutAccount?->verification_status ?? 'unverified'],
            'documents' => $profile->documents->map(fn ($document) => $this->documentPayload($document))->values(),
            'invoiceAuthorization' => $this->invoiceAuthorizationPayload($profile->currentInvoiceAuthorization, (bool) $profile->gst_registered),
            'agreementAccepted' => filled($profile->agreement_accepted_at),
            'submittedAt' => $profile->kyc_submitted_at?->toIso8601String(), 'verifiedAt' => $profile->kyc_verified_at?->toIso8601String(),
        ];
    }

    private function documentPayload(SellerKycDocument $document): array
    {
        return ['id' => $document->public_id, 'type' => $document->document_type, 'section' => $this->sectionForDocumentType($document->document_type), 'name' => $document->original_name, 'mimeType' => $document->mime_type, 'sizeBytes' => $document->size_bytes, 'status' => $document->verification_status, 'uploadedAt' => $document->uploaded_at?->toIso8601String(), 'previewUrl' => url('/api/v1/seller/kyc/documents/'.$document->public_id.'/preview')];
    }

    private function sectionReviews($profile): array
    {
        $reviews = $profile->kyc_section_reviews ?? [];

        return collect(['identity', 'address', 'bank', 'gst', 'declaration'])->mapWithKeys(fn (string $section) => [$section => [
            'status' => $reviews[$section]['status'] ?? 'pending',
            'note' => $reviews[$section]['note'] ?? null,
            'reviewedAt' => $reviews[$section]['reviewedAt'] ?? null,
        ]])->all();
    }

    private function sectionsPayload(SellerProfile $profile): array
    {
        $address = $profile->address_encrypted ?? [];
        $reviews = $this->sectionReviews($profile);
        $documents = $profile->documents->keyBy('document_type');
        $locked = in_array($profile->kyc_status, ['submitted', 'under_review', 'suspended', 'verified'], true);

        $definitions = [
            'identity' => [
                'title' => 'Identity verification',
                'fields' => [
                    'sellerType' => $profile->seller_type,
                    'legalName' => $profile->legal_name,
                    'businessName' => $profile->business_name,
                    'panMasked' => $profile->pan_last_four ? 'XXXXXX'.$profile->pan_last_four : null,
                    'birthOrIncorporationDate' => $profile->birth_or_incorporation_date?->format('Y-m-d'),
                ],
            ],
            'address' => [
                'title' => 'Address verification',
                'fields' => [
                    'taxStateCode' => $profile->tax_state_code,
                    'addressLine1' => $address['addressLine1'] ?? null,
                    'addressLine2' => $address['addressLine2'] ?? null,
                    'city' => $address['city'] ?? null,
                    'postalCode' => $address['postalCode'] ?? null,
                ],
            ],
            'bank' => [
                'title' => 'Payout bank verification',
                'fields' => [
                    'accountHolderName' => $profile->payoutAccount?->account_holder_name,
                    'accountNumberMasked' => $profile->payoutAccount?->account_number_last_four ? 'XXXX'.$profile->payoutAccount->account_number_last_four : null,
                    'ifscMasked' => $profile->payoutAccount?->ifsc_encrypted,
                    'bankName' => $profile->payoutAccount?->bank_name,
                    'upiId' => $profile->payoutAccount?->upi_id_encrypted,
                ],
            ],
            'gst' => [
                'title' => 'GST registration',
                'fields' => [
                    'gstRegistered' => (bool) $profile->gst_registered,
                    'gstin' => $profile->gstin,
                    'agreementAccepted' => filled($profile->agreement_accepted_at),
                    'invoiceAuthorizationAccepted' => filled($profile->currentInvoiceAuthorization?->accepted_at),
                ],
            ],
            'declaration' => [
                'title' => 'Seller declaration & signature',
                'fields' => SellerDeclarationService::details($profile),
            ],
        ];

        return collect($definitions)->map(function (array $definition, string $section) use ($profile, $reviews, $documents, $locked): array {
            $complete = $this->isSectionComplete($profile, $section);
            $reviewStatus = $reviews[$section]['status'];
            $status = match (true) {
                $section === 'declaration' && ! $complete => $reviewStatus === 'needs_action' ? 'needs_action' : 'incomplete',
                $profile->kyc_status === 'verified', $reviewStatus === 'approved' => 'approved',
                $reviewStatus === 'needs_action' => 'needs_action',
                in_array($profile->kyc_status, ['submitted', 'under_review'], true) => 'under_review',
                $complete => 'completed',
                default => 'incomplete',
            };

            $requiredDocuments = collect($this->documentRequirementsForSection($profile, $section))
                ->map(function (array $requirement) use ($documents): array {
                    $document = $documents->get($requirement['type']);

                    return $requirement + ['document' => $document ? $this->documentPayload($document) : null];
                })->values()->all();

            return [
                'key' => $section,
                'title' => $definition['title'],
                'status' => $status,
                'reviewNote' => $reviews[$section]['note'],
                'isComplete' => $complete,
                'isEditable' => $section === 'declaration'
                    ? SellerDeclarationService::canSign($profile)
                    : ! $locked && $reviewStatus !== 'approved',
                'fields' => $definition['fields'],
                'documents' => $requiredDocuments,
            ];
        })->values()->all();
    }

    private function isSectionComplete(SellerProfile $profile, string $section): bool
    {
        $address = $profile->address_encrypted ?? [];
        $documentTypes = $profile->documents->pluck('document_type');

        return match ($section) {
            'identity' => filled($profile->seller_type)
                && filled($profile->legal_name)
                && filled($profile->pan_encrypted)
                && filled($profile->birth_or_incorporation_date)
                && $documentTypes->contains('pan_card'),
            'address' => filled($profile->tax_state_code)
                && filled($address['addressLine1'] ?? null)
                && filled($address['city'] ?? null)
                && filled($address['postalCode'] ?? null)
                && $documentTypes->contains('aadhaar_front')
                && $documentTypes->contains('aadhaar_back'),
            'bank' => filled($profile->payoutAccount?->account_holder_name)
                && filled($profile->payoutAccount?->account_number_encrypted)
                && filled($profile->payoutAccount?->ifsc_encrypted)
                && $documentTypes->contains('bank_proof'),
            'gst' => filled($profile->agreement_accepted_at)
                && (! $profile->gst_registered || (
                    filled($profile->gstin)
                    && $documentTypes->contains('gst_certificate')
                    && filled($profile->currentInvoiceAuthorization?->accepted_at)
                )),
            'declaration' => $profile->hasSignedDeclaration(),
        };
    }

    private function documentRequirementsForSection(SellerProfile $profile, string $section): array
    {
        return match ($section) {
            'identity' => [['type' => 'pan_card', 'label' => 'PAN card', 'required' => true]],
            'address' => [
                ['type' => 'aadhaar_front', 'label' => 'Aadhaar front', 'required' => true],
                ['type' => 'aadhaar_back', 'label' => 'Aadhaar back', 'required' => true],
            ],
            'bank' => [['type' => 'bank_proof', 'label' => 'Bank proof', 'required' => true]],
            'gst' => [['type' => 'gst_certificate', 'label' => 'GST certificate', 'required' => (bool) $profile->gst_registered]],
            'declaration' => [],
        };
    }

    private function documentTypesForSection(string $section): array
    {
        return match ($section) {
            'identity' => ['pan_card', 'business_registration'],
            'address' => ['aadhaar_front', 'aadhaar_back', 'address_proof'],
            'bank' => ['bank_proof'],
            'gst' => ['gst_certificate'],
        };
    }

    private function sectionForDocumentType(string $documentType): string
    {
        return match ($documentType) {
            'pan_card', 'business_registration' => 'identity',
            'aadhaar_front', 'aadhaar_back', 'address_proof' => 'address',
            'bank_proof' => 'bank',
            'gst_certificate' => 'gst',
        };
    }

    private function nextSection(string $section): ?string
    {
        return match ($section) {
            'identity' => 'address',
            'address' => 'bank',
            'bank' => 'gst',
            'gst' => 'declaration',
            'declaration' => null,
        };
    }

    private function ensureSectionEditable(SellerProfile $profile, string $section): void
    {
        if (in_array($profile->kyc_status, ['submitted', 'under_review', 'suspended', 'verified'], true)) {
            throw ValidationException::withMessages(['kyc' => 'This KYC profile cannot be edited in its current status.']);
        }

        $review = ($profile->kyc_section_reviews ?? [])[$section]['status'] ?? null;
        if ($review === 'approved') {
            throw ValidationException::withMessages(['section' => 'This KYC section is already approved and cannot be changed.']);
        }
    }

    private function validateSectionCompletion(SellerProfile $profile, string $section, array $validated, bool $strictIdentityValidation): void
    {
        $errors = [];
        if ($section === 'identity' && blank($validated['pan'] ?? null) && blank($profile->pan_encrypted)) {
            $errors['pan'] = 'Enter a PAN.';
        }
        if ($section === 'bank' && blank($validated['accountNumber'] ?? null) && blank($profile->payoutAccount?->account_number_encrypted)) {
            $errors['accountNumber'] = 'Enter a bank account number.';
        }
        if ($section === 'bank' && blank($validated['ifsc'] ?? null) && blank($profile->payoutAccount?->ifsc_encrypted)) {
            $errors['ifsc'] = 'Enter an IFSC.';
        }
        if ($section === 'gst' && (bool) $validated['gstRegistered']) {
            $gstin = strtoupper((string) ($validated['gstin'] ?? ''));
            if (blank($gstin)) {
                $errors['gstin'] = 'Enter a GSTIN for a GST-registered seller.';
            } elseif ($strictIdentityValidation && (! $this->gstinValidator->isValidGstin($gstin) || ! str_starts_with($gstin, (string) $profile->tax_state_code))) {
                $errors['gstin'] = 'Enter a valid GSTIN matching the selected state.';
            }
            if (! ($validated['invoiceAuthorizationAccepted'] ?? false)) {
                $errors['invoiceAuthorizationAccepted'] = 'Accept the creator invoice authorization.';
            }
        }

        $existingDocuments = $profile->documents->pluck('document_type');
        foreach ($this->documentRequirementsForSection($profile, $section) as $requirement) {
            $required = $requirement['required'];
            if ($section === 'gst') {
                $required = (bool) $validated['gstRegistered'];
            }
            if ($required && ! $existingDocuments->contains($requirement['type'])) {
                $errors[$requirement['type']] = "Upload {$requirement['label']} before completing this section.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function payoutValidationMessages(): array
    {
        return [
            'confirmAccountNumber.required_with' => 'Confirm the bank account number.',
            'confirmAccountNumber.same' => 'The account numbers do not match.',
            'upiId.regex' => 'Enter a valid UPI ID, for example name@bank.',
        ];
    }

    private function invoiceAuthorizationPayload(?CreatorInvoiceAuthorization $authorization, bool $required): array
    {
        $terms = CreatorInvoiceAuthorizationTerms::snapshot();

        return [
            'required' => $required,
            'id' => $authorization?->public_id,
            'status' => $authorization?->status ?? 'not_started',
            'agreementVersion' => $authorization?->agreement_version ?? $terms['version'],
            'agreementText' => $authorization?->agreement_text_snapshot ?? $terms['text'],
            'accepted' => filled($authorization?->accepted_at),
            'acceptedAt' => $authorization?->accepted_at?->toIso8601String(),
            'approvedAt' => $authorization?->approved_at?->toIso8601String(),
            'signature' => $authorization?->hasSignature() ? [
                'name' => $authorization->signature_original_name,
                'mimeType' => $authorization->signature_mime_type,
                'source' => $authorization->signature_source,
                'previewUrl' => url('/api/v1/seller/kyc/invoice-authorization/signature/preview'),
            ] : null,
        ];
    }

    private function signatureResponse(CreatorInvoiceAuthorization $authorization)
    {
        abort_unless(in_array($authorization->signature_mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 415);
        abort_unless(Storage::disk($authorization->signature_disk)->exists($authorization->signature_path), 404);
        $encrypted = Storage::disk($authorization->signature_disk)->get($authorization->signature_path);
        $binary = base64_decode(Crypt::decryptString($encrypted), true);
        abort_if($binary === false || ! hash_equals($authorization->signature_sha256, hash('sha256', $binary)), 409, 'Signature integrity check failed.');

        return response($binary, 200, [
            'Content-Type' => $authorization->signature_mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function resetSectionToDraft(Request $request, SellerProfile $profile, string $section, string $event): void
    {
        $from = $profile->kyc_status;
        $reviews = $profile->kyc_section_reviews ?? [];
        unset($reviews[$section]);
        $profile->update([
            'kyc_status' => 'draft', 'review_note' => null, 'reviewed_by' => null,
            'kyc_section_reviews' => $reviews === [] ? null : $reviews,
            'kyc_submitted_at' => null, 'kyc_verified_at' => null, 'kyc_rejected_at' => null,
        ]);
        $this->kyc->event($profile, $request->user(), $event, $from, 'draft');
    }
}
