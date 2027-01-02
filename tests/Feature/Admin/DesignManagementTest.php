<?php

namespace Tests\Feature\Admin;

use App\Models\Design;
use App\Models\DesignCategory;
use App\Models\DesignFileType;
use App\Models\DesignType;
use App\Models\Machine;
use App\Models\MachineType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DesignManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_staged_files_survive_failed_validation_and_can_be_retried(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $owner = User::factory()->create();
        $this->verifySeller($owner);
        [$machine, $machineType, $category, $type, $fileType] = $this->catalog();
        $this->actingAs($admin);
        $payload = [
            'ownerId' => $owner->public_id, 'machineId' => $machine->public_id,
            'machineTypeId' => $machineType->public_id, 'categoryId' => $category->public_id,
            'designFileTypeId' => $fileType->public_id, 'priceRupees' => '299', 'sequenceType' => 5,
            'variants' => [[
                'typeId' => $type->public_id, 'nameOrNumber' => 'Pallu', 'stitchCount' => 12000,
                'needle' => 12, 'area' => 36, 'height' => 6, 'width' => 6,
            ]],
        ];
        $this->postJson('/admin/designs/validate', $payload + ['stitchCount' => 1, 'previewCount' => 1])
            ->assertOk()->assertJsonPath('valid', true);
        $preview = $this->post('/admin/designs/stage/previewImages', ['file' => UploadedFile::fake()->image('front.jpg')])
            ->assertOk()->json('token');
        $stitch = $this->post('/admin/designs/stage/stitchFiles', ['file' => UploadedFile::fake()->create('original.emb')])
            ->assertOk()->json('token');
        $payload['staged'] = ['previewImages' => [$preview], 'stitchFiles' => [$stitch]];
        $this->post('/admin/designs', array_replace($payload, ['priceRupees' => -1]))->assertSessionHasErrors('priceRupees');
        $this->actingAs(User::factory()->superAdmin()->create())->post('/admin/designs', $payload)->assertSessionHasErrors('previewImages');
        $this->actingAs($admin)->post('/admin/designs', $payload)->assertRedirect(route('admin.designs.index'))->assertSessionHasNoErrors();
        $design = Design::query()->sole();
        $this->assertSame('front.jpg', $design->images[0]['name']);
        $this->assertSame('original.emb', $design->files[0]['name']);
        Storage::disk('public')->assertExists($design->images[0]['path']);
        Storage::disk('local')->assertExists($design->files[0]['path']);
        $this->assertEmpty(Storage::disk('local')->allFiles('design-staging'));
    }

    public function test_admin_can_create_a_design_with_the_complete_catalog_selection(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $owner = User::factory()->create();
        $this->verifySeller($owner);
        [$machine, $machineType, $category, $type, $fileType] = $this->catalog();
        $secondType = DesignType::query()->create([
            'design_category_id' => $category->id,
            'name' => 'Border',
        ]);

        $this->actingAs($admin)->get('/admin/designs/create')->assertOk();

        $payload = [
            'ownerId' => $owner->public_id,
            'machineId' => $machine->public_id,
            'machineTypeId' => $machineType->public_id,
            'categoryId' => $category->public_id,
            'designFileTypeId' => $fileType->public_id,
            'priceRupees' => '299.00',
            'sequenceType' => 5.5,
            'variants' => [
                [
                    'typeId' => $type->public_id,
                    'nameOrNumber' => 'Pallu 101',
                    'stitchCount' => 12000,
                    'needle' => 12,
                    'area' => 36,
                    'height' => 6,
                    'width' => 6,
                ],
                [
                    'typeId' => $secondType->public_id,
                    'nameOrNumber' => 'Border 102',
                    'stitchCount' => 8000,
                    'needle' => 8,
                    'area' => 36,
                    'height' => 3,
                    'width' => 12,
                ],
                [
                    'typeId' => '',
                    'customTypeName' => 'Custom Sleeve',
                    'nameOrNumber' => 'Sleeve 103',
                    'stitchCount' => 6000,
                    'needle' => 6,
                    'area' => 18,
                    'height' => 4,
                    'width' => 7,
                ],
            ],
            'previewImages' => [
                UploadedFile::fake()->image('front.jpg'),
                UploadedFile::fake()->image('back.png'),
            ],
            'stitchFiles' => [
                UploadedFile::fake()->create('original.emb', 6000, 'application/octet-stream'),
                UploadedFile::fake()->create('alternate.dst', 100, 'application/octet-stream'),
            ],
        ];

        $this->actingAs($admin)->post('/admin/designs', array_replace($payload, [
            'variants' => [$payload['variants'][0]],
        ]))->assertSessionHasErrors([
            'variants' => 'You attached 2 stitch files. Add 1 more design specification to continue.',
        ]);
        $this->assertDatabaseCount('designs', 0);

        $this->actingAs($admin)->post('/admin/designs', $payload)
            ->assertRedirect(route('admin.designs.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('designs', [
            'user_id' => $owner->id,
            'design_type_id' => $type->id,
            'design_file_type_id' => $fileType->id,
            'machine_type_id' => $machineType->public_id,
            'category_id' => $category->public_id,
            'title' => 'Pallu 101',
            'file_name' => 'original.emb',
            'sequence_type' => 5.5,
        ]);
        $this->assertDatabaseHas('design_variants', [
            'design_type_id' => $type->id,
            'name_or_number' => 'Pallu 101',
            'needle' => 12,
        ]);
        $this->assertDatabaseHas('design_variants', [
            'design_type_id' => $secondType->id,
            'name_or_number' => 'Border 102',
            'needle' => 8,
        ]);
        $this->assertDatabaseHas('design_variants', [
            'design_type_id' => null,
            'custom_type_name' => 'Custom Sleeve',
            'name_or_number' => 'Sleeve 103',
        ]);
        $createdDesign = Design::query()->where('title', 'Pallu 101')->firstOrFail();
        $this->assertCount(3, $createdDesign->variants);
        $this->assertCount(2, $createdDesign->images);
        $this->assertSame(['front.jpg', 'back.png'], collect($createdDesign->images)->pluck('name')->all());
        $this->assertSame($createdDesign->images[0]['path'], $createdDesign->preview_path);
        $this->assertCount(2, $createdDesign->files);
    }

    public function test_marketplace_user_only_sees_and_manages_their_own_designs(): void
    {
        $marketplaceRole = Role::query()->where('slug', 'marketplace_user')->firstOrFail();
        $seller = User::factory()->create(['role_id' => $marketplaceRole->id]);
        $otherSeller = User::factory()->create();
        $ownDesign = Design::query()->create([
            'user_id' => $seller->id,
            'title' => 'My Design',
            'price_paise' => 10000,
            'size' => '',
            'color' => '',
            'details' => [],
            'images' => [],
            'files' => [],
        ]);
        $otherDesign = Design::query()->create([
            'user_id' => $otherSeller->id,
            'title' => 'Private Other Design',
            'price_paise' => 20000,
            'size' => '',
            'color' => '',
            'details' => [],
            'images' => [],
            'files' => [],
        ]);

        $this->actingAs($seller)
            ->get(route('admin.designs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ownContentOnly', true)
                ->has('designs.data', 1)
                ->where('designs.data.0.id', $ownDesign->public_id));

        $this->actingAs($seller)->get(route('admin.designs.edit', $otherDesign->public_id))->assertNotFound();
        $this->actingAs($seller)->delete(route('admin.designs.destroy', $otherDesign->public_id))->assertNotFound();
        $this->assertDatabaseHas('designs', ['id' => $otherDesign->id, 'deleted_at' => null]);
    }

    public function test_admin_design_rejects_a_machine_type_from_another_machine(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $owner = User::factory()->create();
        [, $machineType, $category, $type, $fileType] = $this->catalog();
        $differentMachine = Machine::query()->create(['name' => 'Different Machine']);

        $this->actingAs($admin)->post('/admin/designs', [
            'ownerId' => $owner->public_id,
            'machineId' => $differentMachine->public_id,
            'machineTypeId' => $machineType->public_id,
            'categoryId' => $category->public_id,
            'designFileTypeId' => $fileType->public_id,
            'priceRupees' => '299.00',
            'sequenceType' => 5.5,
            'variants' => [[
                'typeId' => $type->public_id,
                'nameOrNumber' => 'Invalid selection',
                'stitchCount' => 12000,
                'needle' => 12,
                'area' => 36,
                'height' => 6,
                'width' => 6,
            ]],
            'previewImage' => UploadedFile::fake()->image('preview.jpg'),
            'stitchFiles' => [UploadedFile::fake()->create('original.emb', 100, 'application/octet-stream')],
        ])->assertSessionHasErrors('machineTypeId');

        $this->assertDatabaseMissing('designs', ['title' => 'Invalid selection']);
    }

    public function test_admin_can_create_a_design_with_only_fields_enabled_for_the_machine(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $owner = User::factory()->create();
        $this->verifySeller($owner);
        $machine = Machine::query()->create([
            'name' => 'Simple Machine',
            'design_form_config' => [
                'machineType' => false,
                'category' => false,
                'designTypes' => false,
                'designSpecifications' => false,
                'sequenceType' => false,
                'designFileType' => false,
                'previewImages' => false,
                'stitchFiles' => false,
                'pricing' => false,
            ],
        ]);

        $this->actingAs($admin)->post('/admin/designs', [
            'ownerId' => $owner->public_id,
            'machineId' => $machine->public_id,
        ])->assertRedirect(route('admin.designs.index'));

        $design = Design::query()->firstOrFail();
        $this->assertSame($machine->id, $design->machine_id);
        $this->assertNull($design->machine_type_id);
        $this->assertNull($design->category_id);
        $this->assertNull($design->design_file_type_id);
        $this->assertSame('Untitled design', $design->title);
        $this->assertSame(0, $design->price_paise);
        $this->assertNull($design->preview_path);
        $this->assertNull($design->stitch_path);
        $this->assertCount(0, $design->variants);
    }

    private function verifySeller(User $owner): void
    {
        $owner->sellerProfile()->create([
            'kyc_status' => 'verified',
            'seller_declaration' => ['acceptedAt' => now()->toIso8601String(), 'path' => 'test.enc'],
        ]);
    }

    public function test_non_super_admin_is_the_seller_and_cannot_submit_another_owner(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(RoleAndPermissionSeeder::class);
        $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $this->verifySeller($admin);
        $otherSeller = User::factory()->create();
        $machine = Machine::query()->create([
            'name' => 'Admin Simple Machine',
            'design_form_config' => [
                'machineType' => false,
                'category' => false,
                'designTypes' => false,
                'designSpecifications' => false,
                'sequenceType' => false,
                'designFileType' => false,
                'previewImages' => false,
                'stitchFiles' => false,
                'pricing' => false,
            ],
        ]);

        $this->actingAs($admin)->post('/admin/designs', [
            'ownerId' => $otherSeller->public_id,
            'machineId' => $machine->public_id,
        ])->assertRedirect(route('admin.designs.index'));

        $this->assertDatabaseHas('designs', [
            'user_id' => $admin->id,
            'machine_id' => $machine->id,
        ]);
    }

    public function test_admin_can_replace_design_type_variants_when_editing(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $owner = User::factory()->create();
        [$machine, $machineType, $category, $type, $fileType] = $this->catalog();
        $secondType = DesignType::query()->create([
            'design_category_id' => $category->id,
            'name' => 'Border',
        ]);
        $design = Design::query()->create([
            'user_id' => $owner->id,
            'design_type_id' => $type->id,
            'design_file_type_id' => $fileType->id,
            'machine_type_id' => $machineType->public_id,
            'category_id' => $category->public_id,
            'title' => 'Old pallu',
            'price_paise' => 29900,
            'size' => '6 x 6',
            'color' => '',
            'preview_path' => 'previews/'.$owner->public_id.'/old.jpg',
            'images' => [[
                'name' => 'old.jpg',
                'path' => 'previews/'.$owner->public_id.'/old.jpg',
            ]],
            'stitch_path' => 'stitch/'.$owner->public_id.'/old.emb',
            'file_name' => 'old.emb',
            'files' => [[
                'name' => 'old.emb',
                'path' => 'stitch/'.$owner->public_id.'/old.emb',
            ]],
        ]);
        $design->variants()->create([
            'design_type_id' => $type->id,
            'image_path' => 'variant-images/'.$owner->public_id.'/old-pallu.jpg',
            'image_name' => 'old-pallu.jpg',
            'name_or_number' => 'Old pallu',
            'stitch_count' => 10000,
            'needle' => 10,
            'area' => 36,
            'height' => 6,
            'width' => 6,
        ]);
        Storage::disk('public')->put('variant-images/'.$owner->public_id.'/old-pallu.jpg', 'old image');

        $this->actingAs($admin)
            ->get('/admin/designs/'.$design->public_id.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('design.variants.0.imageName', 'old-pallu.jpg')
                ->where('design.variants.0.imageUri', Storage::disk('public')->url('variant-images/'.$owner->public_id.'/old-pallu.jpg')));

        $payload = [
            'ownerId' => $owner->public_id,
            'machineId' => $machine->public_id,
            'machineTypeId' => $machineType->public_id,
            'categoryId' => $category->public_id,
            'designFileTypeId' => $fileType->public_id,
            'priceRupees' => '349.00',
            'sequenceType' => 7.25,
            'variants' => [[
                'typeId' => $secondType->public_id,
                'image' => UploadedFile::fake()->createWithContent(
                    'new-border.gif',
                    base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==').str_repeat("\0", 6 * 1024 * 1024),
                ),
                'nameOrNumber' => 'New border',
                'stitchCount' => 8000,
                'needle' => 8,
                'area' => 36,
                'height' => 3,
                'width' => 12,
            ]],
            'previewImages' => [
                UploadedFile::fake()->image('new-front.jpg'),
                UploadedFile::fake()->image('new-back.webp'),
            ],
            'stitchFiles' => [
                UploadedFile::fake()->create('new-border.dst', 100, 'application/octet-stream'),
                UploadedFile::fake()->create('new-border.emb', 100, 'application/octet-stream'),
            ],
        ];

        $this->actingAs($admin)->put('/admin/designs/'.$design->public_id, $payload)
            ->assertSessionHasErrors(['variants']);
        $this->assertSame('old.emb', $design->fresh()->file_name);

        $oneSpecification = $payload['variants'];
        $payload['variants'][] = [
            'customTypeName' => 'New sleeve',
            'specificationMode' => 'technical',
            'nameOrNumber' => 'Sleeve 102',
            'stitchCount' => 6000,
            'needle' => 6,
            'area' => 18,
            'height' => 4,
            'width' => 7,
        ];
        $this->actingAs($admin)->put('/admin/designs/'.$design->public_id, $payload)
            ->assertRedirect(route('admin.designs.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('design_variants', [
            'design_id' => $design->id,
            'design_type_id' => $type->id,
        ]);
        $this->assertDatabaseHas('design_variants', [
            'design_id' => $design->id,
            'design_type_id' => $secondType->id,
            'image_name' => 'new-border.gif',
            'name_or_number' => 'New border',
        ]);
        Storage::disk('public')->assertMissing('variant-images/'.$owner->public_id.'/old-pallu.jpg');
        Storage::disk('public')->assertExists($design->fresh()->variants->first()->image_path);
        $design->refresh();
        $this->assertSame(['new-front.jpg', 'new-back.webp'], collect($design->images)->pluck('name')->all());
        $this->assertSame($design->images[0]['path'], $design->preview_path);
        $this->assertSame(['new-border.dst', 'new-border.emb'], collect($design->files)->pluck('name')->all());
        $this->assertSame('new-border.dst', $design->file_name);

        $payload['variants'] = $oneSpecification;
        unset($payload['stitchFiles'], $payload['previewImages']);
        $this->actingAs($admin)->put('/admin/designs/'.$design->public_id, $payload)
            ->assertSessionHasErrors(['variants']);
        $this->assertCount(2, $design->fresh()->variants);
    }

    /** @return array{Machine, MachineType, DesignCategory, DesignType, DesignFileType} */
    private function catalog(): array
    {
        $machine = Machine::query()->create(['name' => 'Embroidery']);
        $machineType = MachineType::query()->create([
            'machine_id' => $machine->id,
            'name' => 'Multi Head',
        ]);
        $category = DesignCategory::query()->create(['name' => 'Saree']);
        $type = DesignType::query()->create([
            'design_category_id' => $category->id,
            'name' => 'Pallu',
        ]);
        $machineType->categories()->attach($category);
        $fileType = DesignFileType::query()->create([
            'name' => 'DST',
            'extension' => 'dst',
        ]);
        $fileType->machines()->attach($machine);

        return [$machine, $machineType, $category, $type, $fileType];
    }
}
