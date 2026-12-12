<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SellerPayoutChangeRequest;
use App\Models\SellerProfile;
use App\Services\SellerKycService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SellerPayoutChangeRequestController extends Controller
{
    public function __construct(private readonly SellerKycService $kyc) {}

    public function show(Request $request)
    {
        $profile = $this->kyc->profile($request->user())->load([
            'payoutAccount',
            'payoutChangeRequests' => fn ($query) => $query->latest('id'),
        ]);

        return ApiResponse::data($this->payload($profile));
    }

    public function store(Request $request)
    {
        $profile = $this->kyc->profile($request->user())->load('payoutAccount');
        if ($profile->kyc_status !== 'verified' || $profile->payoutAccount?->verification_status !== 'verified') {
            throw ValidationException::withMessages([
                'payoutAccount' => 'A verified KYC and payout account are required before requesting bank changes.',
            ]);
        }

        $validated = $request->validate([
            'accountHolderName' => ['required', 'string', 'max:160'],
            'accountNumber' => ['required', 'string', 'regex:/^[0-9]{6,20}$/'],
            'confirmAccountNumber' => ['required', 'string', 'same:accountNumber'],
            'ifsc' => ['required', 'string', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bankName' => ['nullable', 'string', 'max:160'],
            'upiId' => ['nullable', 'string', 'max:160', 'regex:/^[A-Za-z0-9._-]{2,100}@[A-Za-z0-9.-]{2,64}$/'],
            'bankProof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'confirmAccountNumber.same' => 'The account numbers do not match.',
            'upiId.regex' => 'Enter a valid UPI ID, for example name@bank.',
        ]);

        $file = $validated['bankProof'];
        $binary = file_get_contents($file->getRealPath());
        $path = 'seller-payout-changes/'.$profile->user_id.'/'.Str::uuid().'.enc';
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($binary)));

        try {
            $changeRequest = DB::transaction(function () use ($profile, $validated, $file, $binary, $path): SellerPayoutChangeRequest {
                $lockedProfile = SellerProfile::query()->lockForUpdate()->findOrFail($profile->id);
                if ($lockedProfile->payoutChangeRequests()->where('status', 'pending')->exists()) {
                    throw ValidationException::withMessages([
                        'payoutAccount' => 'A payout account change is already pending review.',
                    ]);
                }

                return $lockedProfile->payoutChangeRequests()->create([
                    'account_holder_name' => $validated['accountHolderName'],
                    'account_number_encrypted' => $validated['accountNumber'],
                    'account_number_last_four' => substr($validated['accountNumber'], -4),
                    'ifsc_encrypted' => strtoupper($validated['ifsc']),
                    'bank_name' => $validated['bankName'] ?? null,
                    'upi_id_encrypted' => filled($validated['upiId'] ?? null) ? trim($validated['upiId']) : null,
                    'private_disk' => 'local',
                    'encrypted_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => strlen($binary),
                    'sha256' => hash('sha256', $binary),
                    'status' => 'pending',
                    'submitted_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        $this->kyc->event($profile, $request->user(), 'payout_change_requested', 'verified', 'pending');

        return ApiResponse::data($this->changeRequestPayload($changeRequest), status: 201, message: 'Payout account change submitted for review.');
    }

    public function destroy(Request $request)
    {
        $profile = $this->kyc->profile($request->user());
        $changeRequest = DB::transaction(function () use ($profile): SellerPayoutChangeRequest {
            $lockedProfile = SellerProfile::query()->lockForUpdate()->findOrFail($profile->id);
            $pending = $lockedProfile->payoutChangeRequests()->where('status', 'pending')->lockForUpdate()->first();
            if (! $pending) {
                throw ValidationException::withMessages([
                    'payoutAccount' => 'There is no pending payout account change to cancel.',
                ]);
            }

            $pending->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            return $pending->refresh();
        });

        $this->kyc->event($profile, $request->user(), 'payout_change_cancelled', 'pending', 'cancelled');

        return ApiResponse::data($this->changeRequestPayload($changeRequest), message: 'Pending payout account change cancelled.');
    }

    private function payload(SellerProfile $profile): array
    {
        $pending = $profile->payoutChangeRequests->firstWhere('status', 'pending');

        return [
            'currentAccount' => $profile->payoutAccount ? [
                'accountHolderName' => $profile->payoutAccount->account_holder_name,
                'accountNumberMasked' => $profile->payoutAccount->account_number_last_four ? 'XXXX'.$profile->payoutAccount->account_number_last_four : null,
                'ifsc' => $profile->payoutAccount->ifsc_encrypted,
                'bankName' => $profile->payoutAccount->bank_name,
                'upiId' => $profile->payoutAccount->upi_id_encrypted,
                'status' => $profile->payoutAccount->verification_status,
            ] : null,
            'changeRequest' => $pending ? $this->changeRequestPayload($pending) : null,
            'canRequestChange' => $profile->kyc_status === 'verified'
                && $profile->payoutAccount?->verification_status === 'verified'
                && ! $pending,
        ];
    }

    private function changeRequestPayload(SellerPayoutChangeRequest $changeRequest): array
    {
        return [
            'id' => $changeRequest->public_id,
            'accountHolderName' => $changeRequest->account_holder_name,
            'accountNumberMasked' => 'XXXX'.$changeRequest->account_number_last_four,
            'ifsc' => $changeRequest->ifsc_encrypted,
            'bankName' => $changeRequest->bank_name,
            'upiId' => $changeRequest->upi_id_encrypted,
            'bankProof' => [
                'name' => $changeRequest->original_name,
                'mimeType' => $changeRequest->mime_type,
                'sizeBytes' => $changeRequest->size_bytes,
            ],
            'status' => $changeRequest->status,
            'reviewNote' => $changeRequest->review_note,
            'submittedAt' => $changeRequest->submitted_at?->toIso8601String(),
            'reviewedAt' => $changeRequest->reviewed_at?->toIso8601String(),
        ];
    }
}
