<?php

namespace App\Services;

use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SellerDeclarationService
{
    public const TEXT = 'I confirm that my details are correct and that the documents I’ve submitted are genuine. I’m authorized to sell the designs I list on Textile Design Hub.';

    public static function details(SellerProfile $profile, bool $admin = false): array
    {
        $record = $profile->seller_declaration;
        $signed = $profile->hasSignedDeclaration();

        return [
            'text' => $record['text'] ?? self::TEXT,
            'signed' => $signed,
            'acceptedAt' => $record['acceptedAt'] ?? null,
            'source' => $record['source'] ?? null,
            'previewUrl' => ! $signed ? null : ($admin
                ? route('admin.seller-kyc.declaration.signature', $profile)
                : url('/api/v1/seller/kyc/declaration/signature/preview')),
        ];
    }

    public static function resetToken(SellerProfile $profile): ?string
    {
        if ($profile->kyc_status !== 'verified' || ! $profile->hasSignedDeclaration()) {
            return null;
        }

        return hash('sha256', $profile->getRawOriginal('seller_declaration'));
    }

    public function reset(SellerProfile $profile, User $admin, string $token): void
    {
        DB::transaction(function () use ($profile, $admin, $token): void {
            $profile = SellerProfile::query()->lockForUpdate()->findOrFail($profile->id);
            $currentToken = self::resetToken($profile);
            if ($currentToken === null || ! hash_equals($currentToken, $token)) {
                throw ValidationException::withMessages([
                    'resetToken' => 'The declaration has changed. Refresh the page before resetting it.',
                ]);
            }

            $reviews = $profile->kyc_section_reviews ?? [];
            unset($reviews['declaration']);
            $profile->events()->create([
                'actor_id' => $admin->id,
                'event_type' => 'declaration_reset',
                'from_status' => 'verified',
                'to_status' => 'verified',
                'metadata' => ['previous_declaration' => $profile->getRawOriginal('seller_declaration')],
                'created_at' => now(),
            ]);
            $profile->update(['seller_declaration' => null, 'kyc_section_reviews' => $reviews ?: null]);
        });
    }

    public function sign(SellerProfile $profile, Request $request): void
    {
        $input = $request->validate([
            'accepted' => ['required', 'accepted'],
            'source' => ['required', 'in:drawn,uploaded'],
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $file = $input['file'];
        $binary = $file->get();
        abort_if($binary === false, 422, 'The signature could not be read.');
        $disk = Storage::disk('local');
        $created = [];
        $obsolete = [];
        try {
            DB::transaction(function () use ($profile, $request, $input, $file, $binary, $disk, &$created, &$obsolete): void {
                $profile = SellerProfile::query()->lockForUpdate()->findOrFail($profile->id);
                $verified = $profile->kyc_status === 'verified';
                $reviews = $profile->kyc_section_reviews ?? [];
                if (! self::canSign($profile)
                    || ($reviews['declaration']['status'] ?? null) === 'approved') {
                    throw ValidationException::withMessages(['declaration' => 'This declaration is locked.']);
                }
                $authorization = $profile->currentInvoiceAuthorization()->first();
                if (! $verified && (! $profile->agreement_accepted_at
                    || ($profile->gst_registered && ! $authorization?->accepted_at))) {
                    throw ValidationException::withMessages(['declaration' => 'Complete GST registration first.']);
                }
                $encrypted = Crypt::encryptString(base64_encode($binary));
                $path = 'seller-kyc/'.$profile->user_id.'/declarations/'.Str::uuid().'.enc';
                $created[] = $path;
                abort_unless($disk->put($path, $encrypted), 500);
                $record = [
                    'text' => self::TEXT,
                    'version' => 1,
                    'acceptedAt' => now()->toIso8601String(),
                    'source' => $input['source'],
                    'path' => $path,
                    'mimeType' => $file->getMimeType(),
                    'sha256' => hash('sha256', $binary),
                ];
                if ($profile->hasSignedDeclaration()) {
                    $obsolete[] = $profile->seller_declaration['path'];
                }
                // Keep invoice files independent of later declaration replacements.
                if (! $verified && $profile->gst_registered && $authorization->status !== 'approved') {
                    $invoicePath = 'seller-kyc/'.$profile->user_id.'/invoice-authorizations/'.Str::uuid().'.enc';
                    $created[] = $invoicePath;
                    abort_unless($disk->put($invoicePath, $encrypted), 500);
                    if ($authorization->hasSignature()) {
                        $obsolete[] = $authorization->signature_path;
                    }
                    $authorization->update([
                        'signature_disk' => 'local',
                        'signature_path' => $invoicePath,
                        'signature_original_name' => $file->getClientOriginalName(),
                        'signature_mime_type' => $record['mimeType'],
                        'signature_size_bytes' => strlen($binary),
                        'signature_sha256' => $record['sha256'],
                        'signature_source' => $input['source'],
                    ]);
                }
                unset($reviews['declaration']);
                $profile->seller_declaration = $record;
                $profile->kyc_section_reviews = $reviews;
                $profile->save();
                app(SellerKycService::class)->event($profile, $request->user(), 'declaration_signed', $profile->kyc_status, $profile->kyc_status);
            });
        } catch (Throwable $exception) {
            $disk->delete($created);
            throw $exception;
        }
        $disk->delete($obsolete);
    }

    public static function canSign(SellerProfile $profile): bool
    {
        if ($profile->kyc_status === 'suspended') {
            return false;
        }
        if (in_array($profile->kyc_status, ['submitted', 'under_review', 'verified'], true)) {
            return ! $profile->hasSignedDeclaration();
        }

        return ($profile->kyc_section_reviews['declaration']['status'] ?? null) !== 'approved';
    }

    public function preview(SellerProfile $profile): Response
    {
        abort_unless($profile->hasSignedDeclaration(), 404);
        $record = $profile->seller_declaration;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($record['path']), 404);
        $binary = base64_decode(Crypt::decryptString($disk->get($record['path'])), true);
        abort_if($binary === false || ! hash_equals($record['sha256'], hash('sha256', $binary)), 409);

        return response($binary, 200, [
            'Content-Type' => $record['mimeType'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
