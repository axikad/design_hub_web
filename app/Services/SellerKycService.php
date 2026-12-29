<?php

namespace App\Services;

use App\Models\SellerKycEvent;
use App\Models\SellerProfile;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Illuminate\Support\defer;

class SellerKycService
{
    public function profile(User $user): SellerProfile
    {
        return SellerProfile::query()->firstOrCreate(['user_id' => $user->id], [
            'tax_state_code' => $user->tax_state_code,
            'gst_registered' => (bool) $user->gst_registered,
            'gstin' => $user->gstin,
            'gstin_verification_status' => $user->gst_registered && filled($user->gstin) ? 'unverified' : 'not_provided',
        ]);
    }

    /** @return array{canCreateDraft: bool, canAddDesign: bool, canPublish: bool, canWithdraw: bool, kycStatus: string, nextAction: string|null} */
    public function capabilities(User $user): array
    {
        $profile = $user->sellerProfile;
        $status = $profile?->kyc_status ?? 'not_started';
        $verified = $status === 'verified';
        $canAddDesign = $verified && $profile->hasSignedDeclaration();

        return [
            'canCreateDraft' => true,
            'canAddDesign' => $canAddDesign,
            'canPublish' => $verified,
            'canWithdraw' => $verified && $profile?->payoutAccount?->verification_status === 'verified',
            'kycStatus' => $status,
            'nextAction' => match (true) {
                $canAddDesign => null,
                $verified => 'sign_declaration',
                in_array($status, ['under_review', 'submitted'], true) => 'wait_for_review',
                default => 'complete_kyc',
            },
        ];
    }

    public function ensureCanAddDesign(User $user): void
    {
        $this->ensureCanPublish($user);
        if (! $user->sellerProfile->hasSignedDeclaration()) {
            throw ValidationException::withMessages([
                'declaration' => 'Sign your seller declaration to add designs.',
            ]);
        }
    }

    public function ensureCanPublish(User $user): void
    {
        if (! $this->capabilities($user)['canPublish']) {
            throw ValidationException::withMessages([
                'kyc' => 'Complete and verify your seller KYC before publishing paid marketplace content.',
            ]);
        }
    }

    public function ensureCanWithdraw(User $user): void
    {
        if (! $this->capabilities($user)['canWithdraw']) {
            throw ValidationException::withMessages([
                'kyc' => 'Verified seller KYC and payout bank details are required before requesting a withdrawal.',
            ]);
        }
    }

    public function submit(User $user): SellerProfile
    {
        return DB::transaction(function () use ($user): SellerProfile {
            $profile = SellerProfile::query()->lockForUpdate()->findOrFail($this->profile($user)->id);
            if (in_array($profile->kyc_status, ['submitted', 'under_review'], true)) {
                return $profile;
            }
            if ($profile->kyc_status === 'verified') {
                return $profile;
            }
            if (! $profile->hasSignedDeclaration()) {
                throw ValidationException::withMessages(['declaration' => 'Sign your seller declaration before submitting KYC.']);
            }
            $profile->load(['payoutAccount', 'documents', 'currentInvoiceAuthorization']);
            $address = $profile->address_encrypted ?? [];
            $missing = [];
            foreach ([
                'seller type' => $profile->seller_type, 'legal name' => $profile->legal_name,
                'PAN' => $profile->pan_encrypted, 'date of birth or incorporation' => $profile->birth_or_incorporation_date,
                'address' => $address['addressLine1'] ?? null, 'city' => $address['city'] ?? null,
                'state' => $profile->tax_state_code, 'PIN code' => $address['postalCode'] ?? null,
                'bank account holder name' => $profile->payoutAccount?->account_holder_name,
                'bank account number' => $profile->payoutAccount?->account_number_encrypted,
                'IFSC' => $profile->payoutAccount?->ifsc_encrypted,
                'seller agreement acceptance' => $profile->agreement_accepted_at,
            ] as $label => $value) {
                if (blank($value)) {
                    $missing[] = $label;
                }
            }

            $documentTypes = $profile->documents->pluck('document_type');
            foreach (['pan_card' => 'PAN document', 'aadhaar_front' => 'Aadhaar front', 'aadhaar_back' => 'Aadhaar back', 'bank_proof' => 'bank proof'] as $type => $label) {
                if (! $documentTypes->contains($type)) {
                    $missing[] = $label;
                }
            }
            if ($profile->gst_registered && blank($profile->gstin)) {
                $missing[] = 'GSTIN';
            }
            if ($profile->gst_registered && ! $documentTypes->contains('gst_certificate')) {
                $missing[] = 'GST certificate';
            }
            if ($profile->gst_registered && blank($profile->currentInvoiceAuthorization?->accepted_at)) {
                $missing[] = 'creator invoice authorization';
            }
            if ($profile->gst_registered && ! $profile->currentInvoiceAuthorization?->hasSignature()) {
                $missing[] = 'creator signature';
            }
            if ($missing !== []) {
                throw ValidationException::withMessages(['kyc' => 'Complete: '.implode(', ', $missing).'.']);
            }

            $from = $profile->kyc_status;
            $profile->update([
                'kyc_status' => 'under_review', 'kyc_submitted_at' => now(),
                'kyc_verified_at' => null, 'kyc_rejected_at' => null, 'review_note' => null,
            ]);
            if ($profile->gst_registered) {
                $profile->currentInvoiceAuthorization?->update(['status' => 'under_review']);
            }
            $this->event($profile, $user, 'submitted', $from, 'under_review');
            DB::afterCommit(function () {
                defer(function () {
                    try {
                        $settings = SiteSetting::current();
                        if (! $settings->whatsapp_kyc_enabled) {
                            return;
                        }
                        $templates = app(WhatsAppTemplateService::class);
                        foreach ($settings->kycAlertRecipients() as $recipient) {
                            try {
                                $templates->sendKycAlert($settings, $recipient);
                            } catch (Throwable) {
                                Log::warning('WhatsApp KYC review alert failed for a reviewer.');
                            }
                        }
                    } catch (Throwable) {
                        Log::warning('WhatsApp KYC review alert could not be sent.');
                    }
                });
            });

            return $profile->refresh();
        });
    }

    public function event(SellerProfile $profile, ?User $actor, string $type, ?string $from, string $to, ?string $note = null): void
    {
        // Admin reviews hold the seller profile lock until the approval event is committed.
        $firstApproval = $type === 'admin_review' && $to === 'verified' && $from !== 'verified'
            && ! SellerKycEvent::query()
                ->where('seller_profile_id', $profile->id)
                ->where('event_type', 'admin_review')
                ->where('to_status', 'verified')
                ->exists();

        SellerKycEvent::query()->create([
            'seller_profile_id' => $profile->id, 'actor_id' => $actor?->id, 'event_type' => $type,
            'from_status' => $from, 'to_status' => $to, 'note' => $note, 'created_at' => now(),
        ]);

        if ($from === $to) {
            return;
        }
        if ($firstApproval && $profile->user) {
            $this->sendSellerApprovalAfterCommit($profile->user);
        }

        $notification = match ($type) {
            'admin_review' => match ($to) {
                'verified' => 'kyc_approved',
                'needs_action' => 'kyc_needs_correction',
                'rejected' => 'kyc_rejected',
                'suspended' => 'kyc_suspended',
                default => null,
            },
            'payout_change_approved' => 'payout_change_approved',
            'payout_change_rejected' => 'payout_change_needs_correction',
            default => str_starts_with($type, 'section_') && $to === 'needs_action' ? 'kyc_needs_correction' : null,
        };
        if ($notification !== null) {
            app(NotificationService::class)->afterCommit($profile->user, $notification, [
                'userName' => $profile->user?->name,
                'approvedAt' => $profile->kyc_verified_at?->toIso8601String(),
                'reviewNote' => $note,
            ]);
        }
    }

    private function sendSellerApprovalAfterCommit(User $seller): void
    {
        $recipient = $seller->ownerKey();
        if (! $recipient || blank($seller->mobile_number)) {
            return;
        }
        $name = trim((string) $seller->name);
        $firstName = preg_split('/\s+/', $name, 2)[0] ?: 'there';

        DB::afterCommit(function () use ($recipient, $firstName): void {
            defer(function () use ($recipient, $firstName): void {
                try {
                    app(WhatsAppTemplateService::class)->sendSellerApproval(SiteSetting::current(), $recipient, $firstName);
                } catch (Throwable) {
                    Log::warning('WhatsApp seller KYC approval message could not be sent.');
                }
            });
        });
    }
}
