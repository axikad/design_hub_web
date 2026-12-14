<?php

namespace Tests\Feature\Admin;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\FirebaseNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PRIVATE_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIIEvAIBADANBgkqhkiG9w0BAQEFAASCBKYwggSiAgEAAoIBAQCTBH5LRfcXrOUz
cza8Vsmns9EGIm+80PXnDEE7bVPJ1xEc7pTYRe9q6sGauShF/0+jt4f5Z6Wb2pnd
mMecLyRd5+QgKxEqJ03r1HDDVoJ9773OnlKC5iH/zxO3MGPSyY5KrlqTr9BjC2ew
+lX/n9LkDtFLlDEkxl9wF7WFxkm9EVwI9BIzU9jPc3Tr7jpnpe2hRMoj57v2IBZ4
yS4Hvh43n9lvp9KsvzE8Y3XapaYsTO/vqHuk4IbTcyEwtI0J9DwO5N7ZNOnjRQGl
HxrvDwsWI+z9H5riXIVZuDtPy8QWCJp0L98KP0oRAWIiYyy8VpyvEXw8+nHSpzSr
3h0KyPifAgMBAAECggEAEDl4OJVlkfLOLpHh8gH/6iaBhFRLkYJcCN4E2uqTSxyV
cmRv/7gkFmAG8qzJYYQuBUrNUjxafesvfNGOAdIACO788YHfOJAy3LpKoXwMFZre
Dw3Q3EpKaUEwk1BfS9VbgylfrJnD/RI2pMTTtcytCOcLuPQHQmA0CxpKuZMq8xbq
7tIDfJduuYKnjpoLrIzfk01Akk/x87nNBzDePf8v0O1Vva9XUIRs+/8VOBnskHZ+
NHDQlv052M2JdgBwAYxOfxrhpbm5N5KxFSKnAnrZfmdp8cuuk2VCTdYe5HPTy/PB
fDj3bvZI6ycxjjNcHdn2INkynLAE4+nhVEgmd7f/lQKBgQDPlN3OogsbzHe6wGHV
qNDw86aXz8qO4EgSHCDpUBrZPfctSxPgJCeUpsH5RyuSSu6QBNLkHXfCtdsr9UPR
JfcrVH2rfIiaXqgqTl8GDNuQTqg70DWeMJmYwLLK3ElvpW2tGEFHwBJvfcawwqL6
x1UnaeMP0DIEK5/U0T+QstSrIwKBgQC1TzliJU/pmDvhM9zfsHWpZ0ZiVzXkBbrT
ALht0Q3w9ZVAfGRXEAaTzyD+B5ZxB0H/v9Po1wngM31v6aBpaz4RcG4ln+l1eDEk
3Jvd1qY70aCY+Zp1EpwxtGKFppPTAVq4sOIyag8gJdEioGd24gNaPA4t64fUCYIM
MLhlYKCiVQKBgF23g/yKRCGkyllSCdmAgfSGzCu18GlY8LDcai9rrvNtem7EepCz
Qftm3iRA8Xb2xYXX5659b1hE6lKKRLfkQBcb6jDF5JZtLdcL0vLUUzxvhpyaf9qP
boj8VrwngDAbq8x+KtrN6ITVcCLVfOdjnxpQP+cfw7UGTP60CdK2KjWpAoGACfQ1
hEvkHUD8WJrOT4GSlCBVXuTG0qP148uwVGcbytTQwt+Raq44jjja6NdlzQLG/tF7
Qtc7dZGeG1zKL79xgueXRH2JBaf5mrp53C4CploV5RAfCLpi1N/AYPIKP5Vdc7JS
WM410mABIVOJGp/B61xMsvyxUlTLTPwHw5kQeJkCgYAxEMkzDatP/uO2ZNaJkO67
Mm9viMMIhRz6CV7BZf6fBLXbblmj0YhBEe1wcGfnxBnUEV8eWhP81gWRecykaOJa
4k71nnf9KOUx6/2PZk5Y1rqiO0JM/eSOwxjdFunagx/MfZLhRVCIRPqK7s2vODCX
ypmMzR+lc3hbnJ4VA3PSrQ==
-----END PRIVATE KEY-----
PEM;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_it_sends_a_notification_to_a_stored_device_token(): void
    {
        $device = $this->configuredDevice();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'oauth-token', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/test-project/messages/1']),
        ]);

        $result = app(FirebaseNotificationService::class)->send($device, 'Test title', 'Test message');

        $this->assertTrue($result['sent']);
        $this->assertFalse($result['invalidToken']);
        $this->assertDatabaseHas('user_device_tokens', ['id' => $device->id]);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/messages:send')
            && $request['message']['token'] === 'valid-fcm-token'
            && $request['message']['notification']['title'] === 'Test title');
    }

    public function test_it_removes_a_token_that_firebase_reports_as_unregistered(): void
    {
        $device = $this->configuredDevice();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'oauth-token', 'expires_in' => 3600]),
            'https://fcm.googleapis.com/*' => Http::response([
                'error' => [
                    'status' => 'NOT_FOUND',
                    'message' => 'Requested entity was not found.',
                    'details' => [['errorCode' => 'UNREGISTERED']],
                ],
            ], 404),
        ]);

        $result = app(FirebaseNotificationService::class)->send($device, 'Test title', 'Test message');

        $this->assertFalse($result['sent']);
        $this->assertTrue($result['invalidToken']);
        $this->assertDatabaseMissing('user_device_tokens', ['id' => $device->id]);
    }

    private function configuredDevice(): UserDeviceToken
    {
        SiteSetting::current()->update([
            'firebase_notifications_enabled' => true,
            'firebase_project_id' => 'test-project',
            'firebase_service_account' => [
                'type' => 'service_account',
                'project_id' => 'test-project',
                'client_email' => 'firebase-adminsdk@test-project.iam.gserviceaccount.com',
                'private_key' => self::TEST_PRIVATE_KEY,
                'token_uri' => 'https://oauth2.googleapis.com/token',
            ],
        ]);
        SiteSetting::forgetCache();

        $user = User::factory()->create();

        return UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'device_id' => 'test-device',
            'platform' => 'android',
            'device_name' => 'Test phone',
            'fcm_token' => 'valid-fcm-token',
            'fcm_token_hash' => hash('sha256', 'valid-fcm-token'),
            'last_seen_at' => now(),
        ]);
    }
}
