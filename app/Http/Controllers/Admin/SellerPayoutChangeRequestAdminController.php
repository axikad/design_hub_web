<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SellerPayoutChangeRequest;
use App\Services\SellerKycService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

class SellerPayoutChangeRequestAdminController extends Controller
{
    public function __construct(private readonly SellerKycService $kyc) {}

    public function approve(Request $request, SellerPayoutChangeRequest $payoutChangeRequest): RedirectResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        if ($payoutChangeRequest->status !== 'pending') {
            return back()->withErrors(['payoutAccount' => 'Only a pending payout change can be approved.']);
        }

        $profile = $payoutChangeRequest->sellerProfile()->firstOrFail();
        abort_unless(Storage::disk($payoutChangeRequest->private_disk)->exists($payoutChangeRequest->encrypted_path), 404);
        $newProofPath = 'seller-kyc/'.$profile->user_id.'/'.Str::uuid().'.enc';
        Storage::disk('local')->put(
            $newProofPath,
            Storage::disk($payoutChangeRequest->private_disk)->get($payoutChangeRequest->encrypted_path),
        );

        try {
            DB::transaction(function () use ($request, $payoutChangeRequest, $profile, $validated, $newProofPath): void {
                $change = SellerPayoutChangeRequest::query()->lockForUpdate()->findOrFail($payoutChangeRequest->id);
                if ($change->status !== 'pending') {
                    abort(409, 'This payout change has already been reviewed.');
                }

                $account = $profile->payoutAccount()->lockForUpdate()->first();
                $proof = $profile->documents()->where('document_type', 'bank_proof')->lockForUpdate()->first();
                if ($account || $proof) {
                    $change->previous_payout_record = [
                        'account' => $account?->only([
                            'account_holder_name', 'account_number_encrypted', 'account_number_last_four',
                            'ifsc_encrypted', 'bank_name', 'upi_id_encrypted', 'verification_status',
                            'provider_reference', 'verified_at',
                        ]),
                        'bank_proof' => $proof?->only([
                            'private_disk', 'encrypted_path', 'original_name', 'mime_type',
                            'size_bytes', 'sha256', 'verification_status', 'uploaded_at',
                        ]),
                    ];
                }

                $profile->payoutAccount()->updateOrCreate([], [
                    'account_holder_name' => $change->account_holder_name,
                    'account_number_encrypted' => $change->account_number_encrypted,
                    'account_number_last_four' => $change->account_number_last_four,
                    'ifsc_encrypted' => $change->ifsc_encrypted,
                    'bank_name' => $change->bank_name,
                    'upi_id_encrypted' => $change->upi_id_encrypted,
                    'verification_status' => 'verified',
                    'provider_reference' => null,
                    'verified_at' => now(),
                ]);

                $profile->documents()->updateOrCreate(['document_type' => 'bank_proof'], [
                    'private_disk' => 'local',
                    'encrypted_path' => $newProofPath,
                    'original_name' => $change->original_name,
                    'mime_type' => $change->mime_type,
                    'size_bytes' => $change->size_bytes,
                    'sha256' => $change->sha256,
                    'verification_status' => 'verified',
                    'uploaded_at' => now(),
                ]);

                $change->update([
                    'status' => 'approved',
                    'review_note' => $validated['note'] ?? null,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                ]);

                $reviews = $profile->kyc_section_reviews ?? [];
                $reviews['bank'] = [
                    'status' => 'approved',
                    'note' => $validated['note'] ?? null,
                    'reviewedBy' => $request->user()->id,
                    'reviewedAt' => now()->toIso8601String(),
                ];
                $profile->update(['kyc_section_reviews' => $reviews, 'reviewed_by' => $request->user()->id]);
                $this->kyc->event($profile, $request->user(), 'payout_change_approved', 'pending', 'approved', $validated['note'] ?? null);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($newProofPath);
            throw $exception;
        }

        return back()->with('success', 'Payout account change approved.');
    }

    public function reject(Request $request, SellerPayoutChangeRequest $payoutChangeRequest): RedirectResponse
    {
        $validated = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        if ($payoutChangeRequest->status !== 'pending') {
            return back()->withErrors(['payoutAccount' => 'Only a pending payout change can be rejected.']);
        }

        DB::transaction(function () use ($request, $payoutChangeRequest, $validated): void {
            $change = SellerPayoutChangeRequest::query()->lockForUpdate()->findOrFail($payoutChangeRequest->id);
            if ($change->status !== 'pending') {
                abort(409, 'This payout change has already been reviewed.');
            }
            $change->update([
                'status' => 'rejected',
                'review_note' => $validated['note'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            $this->kyc->event($change->sellerProfile, $request->user(), 'payout_change_rejected', 'pending', 'rejected', $validated['note']);
        });

        return back()->with('success', 'Payout account change rejected.');
    }

    public function preview(SellerPayoutChangeRequest $payoutChangeRequest): HttpResponse
    {
        abort_unless(Storage::disk($payoutChangeRequest->private_disk)->exists($payoutChangeRequest->encrypted_path), 404);
        $encrypted = Storage::disk($payoutChangeRequest->private_disk)->get($payoutChangeRequest->encrypted_path);
        $binary = base64_decode(Crypt::decryptString($encrypted), true);
        abort_if($binary === false || ! hash_equals($payoutChangeRequest->sha256, hash('sha256', $binary)), 409, 'Document integrity check failed.');

        return response($binary, 200, [
            'Content-Type' => $payoutChangeRequest->mime_type,
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $payoutChangeRequest->original_name, 'payout-bank-proof'),
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
