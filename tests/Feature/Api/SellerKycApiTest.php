<?php

namespace Tests\Feature\Api;

use App\Models\SellerKycDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SellerKycApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_can_upload_aadhaar_front_and_back_documents(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        Sanctum::actingAs($seller);

        foreach (['aadhaar_front', 'aadhaar_back'] as $type) {
            $this->post('/api/v1/seller/kyc/documents', [
                'documentType' => $type,
                'file' => UploadedFile::fake()->image("{$type}.jpg"),
            ])->assertCreated()->assertJsonPath('data.type', $type);
        }

        $this->assertSame(2, SellerKycDocument::query()->whereIn('document_type', ['aadhaar_front', 'aadhaar_back'])->count());
    }
}
