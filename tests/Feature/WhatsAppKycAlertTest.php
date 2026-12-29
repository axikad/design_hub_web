<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\SellerKycService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppKycAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SiteSetting::current()->update([
            'whatsapp_access_token' => 'test-token',
            'whatsapp_phone_number_id' => '1234567890',
            'whatsapp_otp_enabled' => false,
        ]);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.fake']]])]);
    }

    public function test_only_super_admin_can_send_a_consented_seller_approval_test(): void
    {
        $url = route('admin.settings.site.seller-approval.test');
        $data = ['testRecipient' => '+919876543210', 'testName' => 'Dhaval', 'testConsent' => true];
        $this->actingAs(User::factory()->create())->post($url, $data)->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post($url, [...$data, 'testConsent' => false])->assertSessionHasErrors('testConsent');
        $this->post($url, [...$data, 'testRecipient' => '9876543210'])->assertSessionHasErrors('testRecipient');
        Http::assertNothingSent();
        $this->post($url, $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['to'] === '919876543210'
            && $request['template']['name'] === 'seller_kyc_approved_bilingual'
            && $request['template']['components'][0]['parameters'] === [
                ['type' => 'text', 'text' => 'Dhaval'],
                ['type' => 'text', 'text' => 'Dhaval'],
            ]);
        $this->assertDatabaseCount('seller_kyc_events', 0);
    }

    public function test_only_first_full_approval_sends_the_seller_template(): void
    {
        $this->withoutDefer();
        $profile = $this->approvalReadyProfile();
        $this->actingAs(User::factory()->superAdmin()->create());
        $url = route('admin.seller-kyc.review', $profile);
        $this->put(route('admin.seller-kyc.sections.review', [$profile, 'identity']), ['status' => 'approved'])
            ->assertSessionHasNoErrors();
        Http::assertNothingSent();

        foreach (['verified', 'verified', 'suspended', 'verified'] as $status) {
            $this->put($url, ['status' => $status, 'note' => 'Reviewed'])->assertSessionHasNoErrors();
        }
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['to'] === '919876543210'
            && $request['template']['name'] === 'seller_kyc_approved_bilingual'
            && $request['template']['language']['code'] === 'en'
            && $request['template']['components'] === [
                ['type' => 'body', 'parameters' => [
                    ['type' => 'text', 'text' => 'Dhaval'],
                    ['type' => 'text', 'text' => 'Dhaval'],
                ]],
            ]);
    }

    public function test_whatsapp_failure_does_not_reverse_approval(): void
    {
        $this->withoutDefer();
        Http::fake(['*' => Http::response(['error' => ['code' => 190]], 401)]);
        $profile = $this->approvalReadyProfile();
        $this->actingAs(User::factory()->superAdmin()->create())
            ->put(route('admin.seller-kyc.review', $profile), ['status' => 'verified'])
            ->assertSessionHasNoErrors();
        Http::assertSentCount(1);
        $this->assertSame('verified', $profile->refresh()->kyc_status);
    }

    private function approvalReadyProfile(): SellerProfile
    {
        $seller = User::factory()->create([
            'name' => 'Dhaval Example', 'country_code' => '+91', 'mobile_number' => '9876543210',
        ]);

        return SellerProfile::query()->create([
            'user_id' => $seller->id,
            'kyc_status' => 'under_review',
            'kyc_section_reviews' => array_fill_keys(['identity', 'address', 'bank', 'gst', 'declaration'], ['status' => 'approved']),
            'seller_declaration' => ['acceptedAt' => now()->toIso8601String(), 'path' => 'test.enc'],
        ]);
    }

    public function test_super_admin_can_save_and_test_the_reviewer_without_enabling_auto_alerts(): void
    {
        $url = route('admin.settings.site.kyc-alerts');
        $data = [
            'enabled' => false,
            'recipients' => ['+919876543210', '+919876543211'],
            'template' => 'tdh_kyc_review_alert',
            'language' => 'en',
        ];
        $this->actingAs(User::factory()->create())->post($url, $data)->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post($url, [...$data, 'enabled' => true])->assertSessionHasErrors('consent');
        $this->post($url, [...$data, 'recipients' => ['+919876543210', '+919876543210']])->assertSessionHasErrors('recipients.1');
        $this->post($url, [...$data, 'enabled' => true, 'consent' => true, 'recipients' => []])->assertSessionHasErrors('recipients');
        $this->post($url, $data)->assertSessionHasNoErrors();
        $settings = SiteSetting::current();
        $this->assertSame($data['recipients'], $settings->kycAlertRecipients());
        $this->assertStringNotContainsString('9876543210', $settings->getRawOriginal('whatsapp_kyc_recipients'));
        $this->assertFalse($settings->whatsapp_kyc_enabled);

        $testUrl = route('admin.settings.site.kyc-alerts.test');
        $this->post($testUrl, ['consent' => true, 'recipient' => '+919876543212'])->assertSessionHasErrors('recipient');
        $this->post($testUrl, ['consent' => true, 'recipient' => '+919876543210'])->assertSessionHasNoErrors();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['to'] === '919876543210'
            && $request['template'] === ['name' => 'tdh_kyc_review_alert', 'language' => ['code' => 'en']]);
    }

    public function test_only_a_complete_submission_sends_one_alert_even_if_retried(): void
    {
        $this->withoutDefer();
        SiteSetting::current()->update(['whatsapp_kyc_enabled' => true, 'whatsapp_kyc_recipient' => '+919876543210']);
        $seller = User::factory()->create();
        $this->actingAs($seller, 'sanctum')->postJson('/api/v1/seller/kyc/submit')->assertUnprocessable();
        Http::assertNothingSent();
        $this->completeProfile($seller);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/v1/seller/kyc/submit')->assertOk()->assertJsonPath('data.status', 'under_review');
        }
        Http::assertSentCount(1);
        $this->assertDatabaseCount('seller_kyc_events', 1);
    }

    public function test_delivery_failure_does_not_undo_kyc_submission(): void
    {
        $this->withoutDefer();
        Http::fake(fn (Request $request) => $request['to'] === '919876543210'
            ? Http::response(['error' => ['code' => 190]], 401)
            : Http::response(['messages' => [['id' => 'wamid.second']]]));
        SiteSetting::current()->update([
            'whatsapp_kyc_enabled' => true,
            'whatsapp_kyc_recipients' => ['+919876543210', '+919876543211'],
        ]);
        $seller = User::factory()->create();
        $this->completeProfile($seller);
        $this->actingAs($seller, 'sanctum')->postJson('/api/v1/seller/kyc/submit')->assertOk();
        $this->assertDatabaseHas('seller_profiles', ['user_id' => $seller->id, 'kyc_status' => 'under_review']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request['to'] === '919876543211');
    }

    private function completeProfile(User $seller): void
    {
        $profile = app(SellerKycService::class)->profile($seller);
        $profile->update([
            'seller_type' => 'individual', 'legal_name' => 'Test seller', 'pan_encrypted' => 'ABCDE1234F',
            'birth_or_incorporation_date' => '1990-01-01', 'tax_state_code' => '24',
            'address_encrypted' => ['addressLine1' => 'Test street', 'city' => 'Surat', 'postalCode' => '395001'],
            'agreement_accepted_at' => now(),
            'seller_declaration' => ['acceptedAt' => now()->toIso8601String(), 'path' => 'test.enc'],
        ]);
        $profile->payoutAccount()->create([
            'account_holder_name' => 'Test seller', 'account_number_encrypted' => '123456789', 'ifsc_encrypted' => 'TEST0001234',
        ]);
        foreach (['pan_card', 'aadhaar_front', 'aadhaar_back', 'bank_proof'] as $type) {
            $profile->documents()->create([
                'document_type' => $type, 'encrypted_path' => 'test', 'original_name' => 'test.pdf',
                'mime_type' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('0', 64), 'uploaded_at' => now(),
            ]);
        }
    }
}
