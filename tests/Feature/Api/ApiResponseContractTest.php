<?php

namespace Tests\Feature\Api;

use App\Models\Design;
use App\Models\DesignCategory;
use App\Models\DesignFileType;
use App\Models\DesignType;
use App\Models\Machine;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\Upload;
use App\Models\User;
use App\Services\UploadService;
use App\Support\ApiResponse;
use Database\Seeders\DesignCatalogSeeder;
use Database\Seeders\DesignFileTypeSeeder;
use Database\Seeders\DesignFormOptionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ApiResponseContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_success_responses_use_the_standard_envelope(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/users/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'User retrieved successfully.')
            ->assertJsonPath('data.id', $user->public_id)
            ->assertJsonStructure(['success', 'message', 'data'])
            ->assertJsonMissingPath('meta')
            ->assertJsonMissingPath('links')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
    }

    public function test_unauthenticated_responses_use_a_stable_error_code(): void
    {
        $this->getJson('/api/v1/users/me')
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'message' => 'Please sign in to continue.',
                'code' => 'AUTH_REQUIRED',
            ])
            ->assertJsonStructure(['success', 'message', 'code'])
            ->assertJsonMissingPath('errors')
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('meta')
            ->assertJsonMissingPath('links');
    }

    public function test_validation_responses_contain_a_code_and_field_errors(): void
    {
        $this->postJson('/api/v1/auth/request-otp', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonStructure(['errors' => ['flow', 'countryCode', 'mobileNumber']]);
    }

    public function test_explicit_static_otp_can_be_used_for_a_production_test_environment(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $machine = Machine::query()->create([
            'public_id' => 'embroidery',
            'name' => 'Embroidery',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        config([
            'app.env' => 'production',
            'designhub.otp_static_enabled' => true,
            'designhub.otp_static_code' => '1234',
            'designhub.otp_log_code' => false,
        ]);

        $payload = [
            'flow' => 'register',
            'name' => 'Rajvi',
            'countryCode' => '+91',
            'mobileNumber' => '9054632726',
            'machineIds' => [$machine->public_id],
        ];

        $this->postJson('/api/v1/auth/request-otp', $payload)->assertOk();

        $response = $this->postJson('/api/v1/auth/verify-otp', $payload + ['code' => '1234'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.name', 'Rajvi')
            ->assertJsonPath('data.user.role.slug', 'marketplace_user')
            ->assertJsonPath('data.user.selectedMachineIds.0', 'embroidery')
            ->assertJsonStructure(['data' => ['accessToken']]);

        $this->assertContains('marketplace.manage_own', $response->json('data.user.permissions'));
        $this->assertContains('dashboard.read', $response->json('data.user.permissions'));
        $this->assertContains('designs.read', $response->json('data.user.permissions'));
        $this->assertContains('folders.create', $response->json('data.user.permissions'));

        $this->assertDatabaseHas('users', [
            'phone_key' => '+919054632726',
            'role_id' => Role::query()->where('slug', 'marketplace_user')->value('id'),
        ]);
        $this->assertDatabaseHas('machine_user', [
            'user_id' => User::query()->where('phone_key', '+919054632726')->value('id'),
            'machine_id' => $machine->id,
        ]);
    }

    public function test_registration_machine_list_is_public_and_machine_selection_is_required(): void
    {
        Machine::query()->create([
            'public_id' => 'embroidery',
            'name' => 'Embroidery',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        Machine::query()->create([
            'public_id' => 'hidden-machine',
            'name' => 'Hidden machine',
            'is_active' => false,
            'sort_order' => 2,
        ]);

        $this->getJson('/api/v1/auth/register/machines')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'embroidery');

        $this->postJson('/api/v1/auth/request-otp', [
            'flow' => 'register',
            'name' => 'Rajvi',
            'countryCode' => '+91',
            'mobileNumber' => '9054632726',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['machineIds']]);
    }

    public function test_mobile_registration_accepts_an_existing_mobile_number_as_referral_code(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $referrer = User::factory()->create([
            'name' => 'Existing Referrer',
            'country_code' => '+91',
            'mobile_number' => '9000000001',
            'phone_key' => '+919000000001',
            'status' => 'active',
        ]);
        $machine = Machine::query()->create([
            'public_id' => 'referral-machine',
            'name' => 'Referral Machine',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        config([
            'designhub.otp_static_enabled' => true,
            'designhub.otp_static_code' => '1234',
        ]);
        $payload = [
            'flow' => 'register',
            'name' => 'Referred User',
            'countryCode' => '+91',
            'mobileNumber' => '9000000002',
            'referralCode' => '9000000001',
            'machineIds' => [$machine->public_id],
        ];

        $this->postJson('/api/v1/auth/request-otp', $payload)->assertOk();
        $this->postJson('/api/v1/auth/verify-otp', $payload + ['code' => '1234'])
            ->assertOk()
            ->assertJsonPath('data.user.referral.code', '9000000002')
            ->assertJsonPath('data.user.referral.referredBy.id', $referrer->public_id);

        $this->assertDatabaseHas('users', [
            'phone_key' => '+919000000002',
            'referrer_id' => $referrer->id,
        ]);
    }

    public function test_mobile_registration_rejects_its_own_mobile_number_as_referral_code(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'self-referral-machine',
            'name' => 'Self Referral Machine',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->postJson('/api/v1/auth/request-otp', [
            'flow' => 'register',
            'name' => 'Self Referral User',
            'countryCode' => '+91',
            'mobileNumber' => '9000000003',
            'referralCode' => '9000000003',
            'machineIds' => [$machine->public_id],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.referralCode.0', 'You cannot use your own mobile number as a referral code.');

        $this->assertDatabaseMissing('otp_challenges', [
            'phone_key' => '+919000000003',
        ]);
    }

    public function test_mobile_registration_uses_the_admin_configured_default_role(): void
    {
        $mobileRole = Role::query()->create([
            'name' => 'Mobile Seller',
            'slug' => 'mobile_seller',
        ]);
        SiteSetting::current()->update(['default_mobile_registration_role_id' => $mobileRole->id]);
        SiteSetting::forgetCache();
        $machine = Machine::query()->create([
            'public_id' => 'sketch-images',
            'name' => 'Sketch images',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        config([
            'designhub.otp_static_enabled' => true,
            'designhub.otp_static_code' => '1234',
        ]);
        $payload = [
            'flow' => 'register',
            'name' => 'Mobile Seller',
            'countryCode' => '+91',
            'mobileNumber' => '9876543210',
            'machineIds' => [$machine->public_id],
        ];

        $this->postJson('/api/v1/auth/request-otp', $payload)->assertOk();
        $this->postJson('/api/v1/auth/verify-otp', $payload + ['code' => '1234'])
            ->assertOk()
            ->assertJsonPath('data.user.role.slug', 'mobile_seller');

        $this->assertDatabaseHas('users', [
            'phone_key' => '+919876543210',
            'role_id' => $mobileRole->id,
        ]);
    }

    public function test_missing_resources_use_the_standard_not_found_response(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/designs/design_missing')
            ->assertNotFound()
            ->assertJson([
                'success' => false,
                'code' => 'design_not_found',
            ]);
    }

    public function test_forbidden_mutations_use_the_standard_authorization_response(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $design = $this->createDesign($owner);
        Sanctum::actingAs($viewer);

        $this->deleteJson('/api/v1/designs/'.$design->public_id)
            ->assertForbidden()
            ->assertJson([
                'success' => false,
                'code' => 'design_delete_forbidden',
            ]);
    }

    public function test_design_lists_include_standardized_pagination_metadata_and_links(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 3) as $index) {
            $this->createDesign($user, ['title' => 'Design '.$index]);
        }
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/designs?per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJson([
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 2,
                    'total' => 3,
                    'last_page' => 2,
                    'from' => 1,
                    'to' => 2,
                ],
            ])
            ->assertJsonStructure([
                'links' => ['first', 'last', 'prev', 'next'],
            ]);
    }

    public function test_design_create_preserves_the_complete_mobile_form_contract(): void
    {
        $user = User::factory()->create();
        $user->sellerProfile()->create(['kyc_status' => 'verified']);
        $this->seed(DesignCatalogSeeder::class);
        $this->seed(DesignFormOptionSeeder::class);
        $this->seed(DesignFileTypeSeeder::class);
        $preview = $this->upload($user, 'public', 'previews/'.$user->public_id.'/front.jpg', 'photo', 'front.jpg');
        $stitch = $this->upload($user, 'local', 'stitch/'.$user->public_id.'/floral.dst', 'stitch', 'floral.dst');
        $uploads = app(UploadService::class);
        Sanctum::actingAs($user);

        $payload = [
            'machineTypeId' => 'machine-embroidery',
            'categoryId' => 'blouse-top',
            'typeId' => 'neckline',
            'designFileTypeId' => 'dst',
            'showPrice' => false,
            'pricePaise' => 29900,
            'details' => [[
                'names' => ['Floral neckline', 'Rose neckline'],
                'stitch' => '24000',
                'needle' => 12,
                'area' => '6 x 6',
                'height' => '6',
                'width' => '6',
            ]],
            'images' => [[
                'name' => 'front.jpg',
                'uri' => $uploads->publicUrl($preview),
            ]],
            'files' => [[
                'name' => 'floral.dst',
                'uri' => $uploads->publicUrl($stitch),
            ]],
            'title' => 'Floral neckline',
            'size' => '6 x 6',
            'color' => 'Gold',
            'imageUri' => $uploads->publicUrl($preview),
            'fileName' => 'floral.dst',
            'fileUri' => $uploads->publicUrl($stitch),
        ];

        $this->postJson('/api/v1/designs', $payload)->assertUnprocessable()->assertJsonValidationErrors('declaration');
        $user->sellerProfile->update(['seller_declaration' => ['acceptedAt' => now()->toIso8601String(), 'path' => 'test.enc']]);
        $user->unsetRelation('sellerProfile');
        $response = $this->postJson('/api/v1/designs', $payload)
            ->assertCreated()
            ->assertJsonPath('data.machineId', 'embroidery')
            ->assertJsonPath('data.machineTypeId', 'machine-embroidery')
            ->assertJsonPath('data.categoryId', 'blouse-top')
            ->assertJsonPath('data.typeId', 'neckline')
            ->assertJsonPath('data.designFileTypeId', 'dst')
            ->assertJsonPath('data.designFileTypeName', 'DST')
            ->assertJsonPath('data.designFileExtension', 'dst')
            ->assertJsonPath('data.showPrice', false)
            ->assertJsonPath('data.details.0.names.1', 'Rose neckline')
            ->assertJsonPath('data.details.0.needle', 12)
            ->assertJsonPath('data.images.0.name', 'front.jpg')
            ->assertJsonPath('data.images.0.sourceUri', $uploads->publicUrl($preview))
            ->assertJsonPath('data.files.0.name', 'floral.dst')
            ->assertJsonPath('data.files.0.displayName', 'Floral neckline.DST')
            ->assertJsonPath('data.displayName', 'Floral neckline.DST')
            ->assertJsonPath('data.title', 'Floral neckline')
            ->assertJsonPath('data.size', '6 × 6');

        $designId = $response->json('data.id');
        $this->assertDatabaseHas('designs', [
            'public_id' => $designId,
            'machine_type_id' => 'machine-embroidery',
            'category_id' => 'blouse-top',
            'show_price' => false,
            'design_file_type_id' => DesignFileType::query()->where('public_id', 'dst')->value('id'),
        ]);

        $created = $response->json('data');
        $updatePayload = $payload;
        $updatePayload['title'] = 'Updated floral neckline';
        $updatePayload['details'][0]['names'][0] = 'Updated floral neckline';
        $updatePayload['images'] = $created['images'];
        $updatePayload['files'] = $created['files'];
        $updatePayload['imageUri'] = $created['imageUri'];
        $updatePayload['fileName'] = $created['fileName'];
        $updatePayload['fileUri'] = $created['fileUri'];

        $this->patchJson('/api/v1/designs/'.$designId, $updatePayload)
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated floral neckline')
            ->assertJsonPath('data.files.0.uri', $created['files'][0]['uri']);

        $viewer = User::factory()->create();
        Sanctum::actingAs($viewer);
        $this->getJson('/api/v1/designs/'.$designId)
            ->assertOk()
            ->assertJsonPath('data.files.0.name', 'floral.dst')
            ->assertJsonPath('data.files.0.uri', null)
            ->assertJsonPath('data.images.0.sourceUri', null)
            ->assertJsonPath('data.fileUri', null);
    }

    public function test_design_options_are_backend_managed_ordered_and_non_paginated(): void
    {
        $this->seed(DesignFormOptionSeeder::class);
        $this->seed(DesignFileTypeSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/catalog/design-options')
            ->assertOk()
            ->assertJsonPath('message', 'Design options retrieved successfully.')
            ->assertJsonPath('data.machines.0.id', 'embroidery')
            ->assertJsonPath('data.machines.0.machineTypeIds.0', 'machine-embroidery')
            ->assertJsonPath('data.machines.0.designFileTypeIds.0', 'emb')
            ->assertJsonFragment(['id' => 'machine-embroidery', 'name' => 'Multi Head'])
            ->assertJsonFragment(['id' => 'sequin', 'name' => 'Sequin'])
            ->assertJsonFragment(['id' => 'multi-sequin', 'name' => 'Multi Sequin'])
            ->assertJsonFragment(['id' => 'air-jet-loom', 'name' => 'Air Jet Loom'])
            ->assertJsonFragment(['id' => 'dobby-air-jet', 'machineId' => 'air-jet-loom'])
            ->assertJsonFragment(['id' => 'jacquard-air-jet', 'machineId' => 'air-jet-loom'])
            ->assertJsonPath('data.machineTypes.0.id', 'machine-embroidery')
            ->assertJsonPath('data.machineTypes.0.machineId', 'embroidery')
            ->assertJsonPath('data.categories.0.id', 'saree')
            ->assertJsonPath('data.categories.0.machineTypeIds.0', 'machine-embroidery')
            ->assertJsonMissingPath('meta')
            ->assertJsonMissingPath('links');
    }

    public function test_design_create_and_update_support_multiple_design_types(): void
    {
        $user = User::factory()->create();
        $user->sellerProfile()->create([
            'kyc_status' => 'verified',
            'seller_declaration' => ['acceptedAt' => now()->toIso8601String(), 'path' => 'test.enc'],
        ]);
        $this->seed(DesignCatalogSeeder::class);
        $this->seed(DesignFormOptionSeeder::class);
        $this->seed(DesignFileTypeSeeder::class);
        $machine = Machine::query()->where('public_id', 'embroidery')->firstOrFail();
        $preview = $this->upload($user, 'public', 'previews/'.$user->public_id.'/multi.jpg', 'photo', 'multi.jpg');
        $sleeveImage = $this->upload($user, 'public', 'previews/'.$user->public_id.'/sleeve.jpg', 'photo', 'sleeve.jpg');
        $stitch = $this->upload($user, 'local', 'stitch/'.$user->public_id.'/multi.emb', 'stitch', 'multi.emb');
        $secondStitch = $this->upload($user, 'local', 'stitch/'.$user->public_id.'/sleeve.emb', 'stitch', 'sleeve.emb');
        $uploads = app(UploadService::class);
        Sanctum::actingAs($user);

        $payload = [
            'machineTypeId' => 'machine-embroidery',
            'categoryId' => 'blouse-top',
            'designFileTypeId' => 'emb',
            'showPrice' => true,
            'pricePaise' => 19900,
            'sequenceType' => 4.5,
            'designTypes' => [
                [
                    'typeId' => 'neckline',
                    'specificationMode' => 'technical',
                    'details' => [
                        'nameOrNumber' => 'Neck 101',
                        'stitchCount' => 12000,
                        'needle' => 8,
                        'area' => 24.5,
                        'height' => 6.5,
                        'width' => 8,
                    ],
                ],
                [
                    'typeId' => 'sleeve',
                    'specificationMode' => 'design_property',
                    'details' => [
                        'image' => [
                            'name' => 'sleeve.jpg',
                            'uri' => $uploads->publicUrl($sleeveImage),
                        ],
                        'nameOrNumber' => 'Sleeve 202',
                        'stitchCount' => 9000,
                        'needle' => 6,
                        'area' => 18,
                        'height' => 5,
                        'width' => 7,
                    ],
                ],
                [
                    'customTypeName' => 'Custom Panel',
                    'details' => [
                        'nameOrNumber' => 'Panel 303',
                        'stitchCount' => 7000,
                        'needle' => 7,
                        'area' => 20,
                        'height' => 5,
                        'width' => 8,
                    ],
                ],
            ],
            'images' => [[
                'name' => 'multi.jpg',
                'uri' => $uploads->publicUrl($preview),
            ]],
            'files' => [[
                'name' => 'multi.emb',
                'uri' => $uploads->publicUrl($stitch),
            ], [
                'name' => 'sleeve.emb',
                'uri' => $uploads->publicUrl($secondStitch),
            ]],
        ];

        $tooFewSpecifications = array_replace($payload, ['designTypes' => [$payload['designTypes'][0]]]);
        $this->postJson('/api/v1/designs', $tooFewSpecifications)
            ->assertUnprocessable()
            ->assertJsonPath('errors.designTypes.0', 'You attached 2 stitch files. Add 1 more design specification to continue.');

        $response = $this->postJson('/api/v1/designs', $payload)
            ->assertCreated()
            ->assertJsonPath('data.title', 'Neck 101')
            ->assertJsonPath('data.typeId', 'neckline')
            ->assertJsonPath('data.designTypes.0.typeId', 'neckline')
            ->assertJsonPath('data.designTypes.0.specificationMode', 'technical')
            ->assertJsonPath('data.designTypes.0.details.needle', 8)
            ->assertJsonPath('data.designTypes.1.typeId', 'sleeve')
            ->assertJsonPath('data.designTypes.1.specificationMode', 'design_property')
            ->assertJsonPath('data.designTypes.1.details.image.name', 'sleeve.jpg')
            ->assertJsonPath('data.designTypes.1.details.image.uri', $uploads->publicUrl($sleeveImage))
            ->assertJsonPath('data.designTypes.1.details.nameOrNumber', 'Sleeve 202')
            ->assertJsonPath('data.designTypes.2.typeId', null)
            ->assertJsonPath('data.designTypes.2.customTypeName', 'Custom Panel')
            ->assertJsonPath('data.designTypes.2.isCustom', true)
            ->assertJsonPath('data.sequenceType', '4.50')
            ->assertJsonPath('data.measurementUnit', 'mm')
            ->assertJsonMissingPath('data.designTypes.2.details.sequenceType');

        $designId = $response->json('data.id');
        $this->patchJson('/api/v1/designs/'.$designId, $tooFewSpecifications)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('designTypes');

        $this->assertDatabaseCount('design_variants', 3);
        $this->assertDatabaseHas('design_variants', [
            'design_id' => Design::query()->where('public_id', $designId)->value('id'),
            'design_type_id' => DesignType::query()->where('public_id', 'neckline')->value('id'),
            'specification_mode' => 'technical',
        ]);
        $this->assertDatabaseHas('design_variants', [
            'design_id' => Design::query()->where('public_id', $designId)->value('id'),
            'design_type_id' => DesignType::query()->where('public_id', 'sleeve')->value('id'),
            'specification_mode' => 'design_property',
        ]);

        $payload['designTypes'] = [$payload['designTypes'][1]];
        $payload['files'] = [$payload['files'][0]];
        $payload['designTypes'][0]['details']['nameOrNumber'] = 'Sleeve updated';

        $this->patchJson('/api/v1/designs/'.$designId, $payload)
            ->assertOk()
            ->assertJsonCount(1, 'data.designTypes')
            ->assertJsonPath('data.designTypes.0.typeId', 'sleeve')
            ->assertJsonPath('data.designTypes.0.details.image.name', 'sleeve.jpg')
            ->assertJsonPath('data.title', 'Sleeve updated');

        $this->assertDatabaseCount('design_variants', 1);

        $payload['designTypes'][0]['details']['removeImage'] = true;
        $payload['designTypes'][0]['specificationMode'] = 'technical';
        unset($payload['designTypes'][0]['details']['image']);

        $this->patchJson('/api/v1/designs/'.$designId, $payload)
            ->assertOk()
            ->assertJsonPath('data.designTypes.0.details.image', null);
    }

    public function test_design_options_can_be_loaded_from_separate_catalog_endpoints(): void
    {
        $this->seed(DesignFormOptionSeeder::class);
        $this->seed(DesignCatalogSeeder::class);
        $this->seed(DesignFileTypeSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/catalog/machines')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'embroidery');

        $this->getJson('/api/v1/catalog/machines/embroidery/machine-types')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'machine-embroidery')
            ->assertJsonPath('data.0.machineId', 'embroidery');

        $this->getJson('/api/v1/catalog/machines/air-jet-loom/machine-types')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'dobby-air-jet')
            ->assertJsonPath('data.1.id', 'jacquard-air-jet');

        $this->getJson('/api/v1/catalog/machines/embroidery/design-file-types')
            ->assertOk()
            ->assertJsonPath('message', 'Machine design file types retrieved successfully.')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', 'emb')
            ->assertJsonPath('data.0.machineId', 'embroidery');

        $this->getJson('/api/v1/catalog/machine-types/machine-embroidery/categories')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'saree')
            ->assertJsonPath('data.0.machineTypeId', 'machine-embroidery');

        $this->getJson('/api/v1/catalog/machine-types/sequin/categories')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', 'saree')
            ->assertJsonPath('data.1.id', 'blouse-top');

        $this->getJson('/api/v1/catalog/machine-types/multi-sequin/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'saree');

        $this->getJson('/api/v1/catalog/machine-types/dobby-air-jet/categories')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.id', 'general');

        $this->getJson('/api/v1/catalog/machine-types/jacquard-air-jet/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'saree');

        $this->getJson('/api/v1/catalog/categories/saree/types')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'pallu')
            ->assertJsonPath('data.0.categoryId', 'saree');
    }

    public function test_design_file_types_are_active_ordered_and_non_paginated(): void
    {
        $this->seed(DesignFormOptionSeeder::class);
        $this->seed(DesignFileTypeSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/catalog/design-file-types')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Design file types retrieved successfully.')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', 'emb')
            ->assertJsonPath('data.0.name', 'EMB')
            ->assertJsonPath('data.0.extension', 'emb')
            ->assertJsonPath('data.1.id', 'dst')
            ->assertJsonPath('data.2.id', 'dhb')
            ->assertJsonMissingPath('meta')
            ->assertJsonMissingPath('links');

        $this->getJson('/api/v1/catalog/design-file-types?machineId=embroidery')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_one_design_type_can_be_returned_for_multiple_categories(): void
    {
        $firstCategory = DesignCategory::query()->create(['name' => 'Saree']);
        $secondCategory = DesignCategory::query()->create(['name' => 'Blouse']);
        $type = DesignType::query()->create([
            'design_category_id' => $firstCategory->id,
            'name' => 'Shared Border',
        ]);
        $type->categories()->sync([$firstCategory->id, $secondCategory->id]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/catalog/categories/'.$firstCategory->public_id.'/types')
            ->assertOk()
            ->assertJsonPath('data.0.id', $type->public_id);

        $this->getJson('/api/v1/catalog/categories/'.$secondCategory->public_id.'/types')
            ->assertOk()
            ->assertJsonPath('data.0.id', $type->public_id);
    }

    public function test_design_display_name_uses_selected_and_actual_file_extensions(): void
    {
        $this->seed(DesignFileTypeSeeder::class);
        $fileType = DesignFileType::query()->where('public_id', 'dst')->firstOrFail();
        $design = $this->createDesign(User::factory()->create(), [
            'title' => 'Abcd',
            'design_file_type_id' => $fileType->id,
            'file_name' => 'original.emb',
        ]);

        $this->assertSame('Abcd.DST', $design->display_name);
        $this->assertSame('Abcd.EMB', $design->displayNameFor('original.emb'));
        $this->assertSame('Abcd.PES', $design->displayNameFor('second.pes'));
        $this->assertSame('Abcd.DST', $design->displayNameFor('original'));

        $design->title = 'Abcd.emb.EMB.dst';
        $this->assertSame('Abcd.DST', $design->display_name);
        $this->assertSame('Abcd.EMB', $design->displayNameFor('original.emb'));
        $design->setRelation('fileType', null);
        $design->title = '101.emb.emb';
        $this->assertSame('101.EMB', $design->display_name);
    }

    public function test_nested_design_validation_errors_use_precise_field_paths(): void
    {
        $user = User::factory()->create();
        $type = $this->designType();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/designs', [
            'typeId' => $type->public_id,
            'pricePaise' => 29900,
            'title' => 'Broken design',
            'size' => '6 x 6',
            'color' => 'Gold',
            'imageUri' => 'https://example.test/front.jpg',
            'fileName' => 'broken.dst',
            'fileUri' => 'https://example.test/broken.dst',
            'details' => [[
                'names' => ['Broken design'],
                'needle' => 12,
                'area' => '6 x 6',
                'height' => '6',
                'width' => '6',
            ]],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonStructure(['errors' => ['details.0.stitch']]);
    }

    public function test_non_image_design_files_are_not_restricted_by_mime_type(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->post('/api/v1/uploads', [
            'file' => UploadedFile::fake()->create('machine-design.pes', 6000, 'application/x-custom-design'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('uploads', [
            'user_id' => $user->id,
            'kind' => 'stitch',
            'original_name' => 'machine-design.pes',
        ]);
    }

    public function test_additional_raster_image_types_are_accepted(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');

        $this->post('/api/v1/uploads', [
            'file' => UploadedFile::fake()->createWithContent('preview.gif', $gif),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('uploads', [
            'user_id' => $user->id,
            'kind' => 'photo',
            'original_name' => 'preview.gif',
            'mime' => 'image/gif',
        ]);
    }

    public function test_rate_limits_use_the_standard_error_response(): void
    {
        Route::middleware('throttle:1,1')->get('/api/v1/test-rate-limit', function () {
            return ApiResponse::success('Allowed.');
        });

        $this->getJson('/api/v1/test-rate-limit')->assertOk();
        $this->getJson('/api/v1/test-rate-limit')
            ->assertStatus(429)
            ->assertJson([
                'success' => false,
                'code' => 'rate_limited',
            ]);
    }

    public function test_conflicts_and_unexpected_exceptions_do_not_expose_internal_details(): void
    {
        Route::get('/api/v1/test-conflict', fn () => abort(409, 'Sensitive conflict detail'));
        Route::get('/api/v1/test-failure', fn () => throw new RuntimeException('Sensitive internal detail'));

        $this->getJson('/api/v1/test-conflict')
            ->assertStatus(409)
            ->assertJsonPath('code', 'conflict')
            ->assertDontSee('Sensitive conflict detail');

        $this->getJson('/api/v1/test-failure')
            ->assertStatus(500)
            ->assertJson([
                'success' => false,
                'message' => 'An unexpected error occurred.',
                'code' => 'internal_error',
            ])
            ->assertDontSee('Sensitive internal detail')
            ->assertJsonMissingPath('exception')
            ->assertJsonMissingPath('trace');
    }

    private function createDesign(User $owner, array $attributes = []): Design
    {
        $type = $this->designType();

        return Design::query()->create(array_merge([
            'user_id' => $owner->id,
            'design_type_id' => $type->id,
            'title' => 'Test Design',
            'price_paise' => 1000,
            'size' => '6 inch hoop',
            'color' => 'Gold',
            'preview_path' => null,
            'stitch_path' => null,
            'file_name' => null,
        ], $attributes));
    }

    private function designType(): DesignType
    {
        $category = DesignCategory::query()->firstOrCreate(
            ['name' => 'Test Category'],
            ['is_active' => true, 'sort_order' => 1],
        );

        return DesignType::query()->firstOrCreate(
            ['design_category_id' => $category->id, 'name' => 'Test Type'],
            ['is_active' => true, 'sort_order' => 1],
        );
    }

    private function upload(
        User $user,
        string $disk,
        string $path,
        string $kind,
        string $name,
    ): Upload {
        return Upload::query()->create([
            'user_id' => $user->id,
            'disk' => $disk,
            'path' => $path,
            'kind' => $kind,
            'original_name' => $name,
            'mime' => $kind === 'photo' ? 'image/jpeg' : 'application/octet-stream',
            'size_bytes' => 100,
        ]);
    }
}
