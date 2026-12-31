<?php

namespace Tests\Feature\Api;

use App\Models\Design;
use App\Models\DesignCategory;
use App\Models\DesignFileType;
use App\Models\DesignType;
use App\Models\Machine;
use App\Models\MachineType;
use App\Models\Upload;
use App\Models\User;
use App\Services\UploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MachineDesignFormConfigApiTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedSeller(): User
    {
        $seller = User::factory()->create();
        $seller->sellerProfile()->create([
            'kyc_status' => 'verified',
            'seller_declaration' => ['acceptedAt' => now()->toIso8601String(), 'path' => 'test.enc'],
        ]);

        return $seller;
    }

    public function test_validation_checks_pending_attachments_without_creating_a_design(): void
    {
        $machine = Machine::query()->create([
            'name' => 'Preflight machine',
            'is_active' => true,
            'design_form_config' => [
                'machineType' => false, 'category' => false, 'designTypes' => false,
                'designSpecifications' => false, 'sequenceType' => false, 'designFileType' => false,
                'previewImages' => true, 'stitchFiles' => true, 'pricing' => true,
            ],
        ]);
        $payload = [
            'machineId' => $machine->public_id,
            'pricePaise' => 100,
            'images' => [['name' => 'preview.png', 'uri' => 'pending-upload']],
            'files' => [['name' => 'sample.emb', 'uri' => 'pending-upload']],
        ];
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/designs/validate', $payload)->assertJsonValidationErrors('kyc');
        Sanctum::actingAs($this->verifiedSeller());
        $this->postJson('/api/v1/designs/validate', array_replace($payload, ['pricePaise' => 0, 'files' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors(['pricePaise', 'files']);
        $this->postJson('/api/v1/designs/validate', $payload)->assertOk()->assertJsonPath('data.valid', true);
        $this->postJson('/api/v1/designs', $payload)->assertUnprocessable()->assertJsonValidationErrors('images.0.uri');
        $this->assertDatabaseCount('designs', 0);
        $this->assertDatabaseCount('uploads', 0);
    }

    public function test_catalog_returns_normalized_design_form_config(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'simple-machine',
            'name' => 'Simple Machine',
            'is_active' => true,
            'sort_order' => 1,
            'design_form_config' => [
                'machineType' => false,
                'stitchFiles' => false,
            ],
        ]);
        $user = User::factory()->create();
        $user->machines()->attach($machine);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/catalog/machines')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'simple-machine')
            ->assertJsonPath('data.0.designFormConfig.machineType', false)
            ->assertJsonPath('data.0.designFormConfig.title', false)
            ->assertJsonPath('data.0.designFormConfig.category', true)
            ->assertJsonPath('data.0.designFormConfig.designTypes', true)
            ->assertJsonPath('data.0.designFormConfig.specificationModes.designProperty', true)
            ->assertJsonPath('data.0.designFormConfig.specificationModes.technicalSpecifications', true)
            ->assertJsonPath('data.0.designFormConfig.designSpecifications', true)
            ->assertJsonPath('data.0.designFormConfig.stitchFiles', false)
            ->assertJsonPath('data.0.designFormConfig.designFileType', true)
            ->assertJsonPath('data.0.designFormConfig.previewImages', true)
            ->assertJsonPath('data.0.designFormConfig.required.machineType', false)
            ->assertJsonPath('data.0.designFormConfig.required.title', false)
            ->assertJsonPath('data.0.designFormConfig.required.category', true)
            ->assertJsonPath('data.0.designFormConfig.required.stitchFiles', false)
            ->assertJsonPath('data.0.designFormConfig.required.previewImages', true)
            ->assertJsonPath('data.0.designFormConfig.specificationFields.height', true)
            ->assertJsonPath('data.0.designFormConfig.specificationFields.sequinUsed', false)
            ->assertJsonPath('data.0.designFormConfig.specificationFields.beadUsed', false)
            ->assertJsonPath('data.0.designFormConfig.specificationFields.image', true)
            ->assertJsonPath('data.0.designFormConfig.specificationFields.required.image', false)
            ->assertJsonPath('data.0.designFormConfig.specificationFields.required.height', true);
    }

    public function test_visible_fields_can_be_optional_for_a_machine(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'optional-fields-machine',
            'name' => 'Optional Fields Machine',
            'is_active' => true,
            'sort_order' => 1,
            'design_form_config' => [
                'machineType' => true,
                'category' => true,
                'designTypes' => true,
                'designSpecifications' => true,
                'sequenceType' => true,
                'designFileType' => true,
                'previewImages' => true,
                'stitchFiles' => true,
                'pricing' => true,
                'required' => array_fill_keys([
                    'machineType',
                    'category',
                    'designTypes',
                    'designSpecifications',
                    'sequenceType',
                    'designFileType',
                    'previewImages',
                    'stitchFiles',
                    'pricing',
                ], false),
            ],
        ]);
        $user = $this->verifiedSeller();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/designs', [
            'machineId' => $machine->public_id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.machineId', $machine->public_id)
            ->assertJsonPath('data.machineTypeId', null)
            ->assertJsonPath('data.categoryId', null)
            ->assertJsonPath('data.pricePaise', 0)
            ->assertJsonCount(0, 'data.designTypes')
            ->assertJsonCount(0, 'data.images')
            ->assertJsonCount(0, 'data.files');
    }

    public function test_design_can_be_created_with_only_fields_enabled_for_its_machine(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'minimal-machine',
            'name' => 'Minimal Machine',
            'is_active' => true,
            'sort_order' => 1,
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
        $user = $this->verifiedSeller();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/designs', [
            'machineId' => $machine->public_id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Untitled design')
            ->assertJsonPath('data.machineId', 'minimal-machine')
            ->assertJsonPath('data.machineTypeId', null)
            ->assertJsonPath('data.categoryId', null)
            ->assertJsonPath('data.designFileTypeId', null)
            ->assertJsonPath('data.pricePaise', 0)
            ->assertJsonPath('data.hasFile', false)
            ->assertJsonCount(0, 'data.designTypes')
            ->assertJsonCount(0, 'data.images')
            ->assertJsonCount(0, 'data.files');

        $design = Design::query()->firstOrFail();

        $this->assertSame($machine->id, $design->machine_id);
        $this->assertNull($design->machine_type_id);
        $this->assertNull($design->category_id);
        $this->assertNull($design->design_file_type_id);
        $this->assertNull($design->stitch_path);
    }

    public function test_design_without_specifications_uses_preview_filename_as_its_title(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'sketch-images',
            'name' => 'Sketch images',
            'is_active' => true,
            'sort_order' => 1,
            'design_form_config' => [
                'machineType' => false,
                'category' => false,
                'designTypes' => false,
                'designSpecifications' => false,
                'sequenceType' => false,
                'designFileType' => false,
                'previewImages' => true,
                'stitchFiles' => false,
                'pricing' => true,
            ],
        ]);
        $user = $this->verifiedSeller();
        $preview = Upload::query()->create([
            'user_id' => $user->id,
            'disk' => 'public',
            'path' => 'previews/'.$user->public_id.'/1000000838.jpg',
            'kind' => 'photo',
            'original_name' => '1000000838.jpg',
            'mime' => 'image/jpeg',
            'size_bytes' => 100,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/designs', [
            'machineId' => $machine->public_id,
            'pricePaise' => 39900,
            'images' => [[
                'name' => '1000000838.jpg',
                'uri' => app(UploadService::class)->publicUrl($preview),
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', '1000000838')
            ->assertJsonPath('data.pricePaise', 39900);

        $this->assertDatabaseHas('designs', [
            'machine_id' => $machine->id,
            'title' => '1000000838',
            'price_paise' => 39900,
        ]);
    }

    public function test_machine_can_require_an_explicit_design_title(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'title-machine',
            'name' => 'Title Machine',
            'is_active' => true,
            'sort_order' => 1,
            'design_form_config' => [
                'title' => true,
                'machineType' => false,
                'category' => false,
                'designTypes' => false,
                'designSpecifications' => false,
                'sequenceType' => false,
                'designFileType' => false,
                'previewImages' => false,
                'stitchFiles' => false,
                'pricing' => false,
                'required' => ['title' => true],
            ],
        ]);
        $user = $this->verifiedSeller();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/designs', ['machineId' => $machine->public_id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Some details need your attention.')
            ->assertJsonPath('errors.title.0', 'Enter a design title.');

        $this->postJson('/api/v1/designs', [
            'machineId' => $machine->public_id,
            'title' => 'Floral Sketch 101',
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Floral Sketch 101');

        $this->assertDatabaseHas('designs', [
            'machine_id' => $machine->id,
            'title' => 'Floral Sketch 101',
        ]);
    }

    public function test_design_validation_returns_all_actionable_top_level_errors(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/designs', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Some details need your attention.')
            ->assertJsonPath('errors.machineId.0', 'Select a machine.')
            ->assertJsonPath('errors.machineTypeId.0', 'Select a machine type.')
            ->assertJsonPath('errors.categoryId.0', 'Choose a category.')
            ->assertJsonPath('errors.designTypes.0', 'Choose at least one design type.')
            ->assertJsonPath('errors.designFileTypeId.0', 'Select a design file type.')
            ->assertJsonPath('errors.pricePaise.0', 'Enter a valid price.')
            ->assertJsonPath('errors.images.0', 'Attach at least one preview image.')
            ->assertJsonPath('errors.files.0', 'Attach at least one design file.');
    }

    public function test_technical_specification_errors_are_indexed_for_create_and_update(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'validation-machine',
            'name' => 'Validation Machine',
            'is_active' => true,
            'sort_order' => 1,
            'design_form_config' => [
                'machineType' => false,
                'category' => true,
                'designTypes' => true,
                'designSpecifications' => true,
                'sequenceType' => false,
                'designFileType' => false,
                'previewImages' => false,
                'stitchFiles' => false,
                'pricing' => false,
                'specificationModes' => [
                    'designProperty' => true,
                    'technicalSpecifications' => true,
                ],
                'specificationFields' => [
                    'image' => true,
                    'nameOrNumber' => true,
                    'stitchCount' => true,
                    'needle' => true,
                    'area' => true,
                    'height' => true,
                    'width' => true,
                    'required' => [
                        'image' => false,
                        'nameOrNumber' => true,
                        'stitchCount' => true,
                        'needle' => true,
                        'area' => true,
                        'height' => true,
                        'width' => true,
                    ],
                ],
            ],
        ]);
        $machineType = MachineType::query()->create([
            'machine_id' => $machine->id,
            'name' => 'Validation Type',
            'is_active' => true,
        ]);
        $category = DesignCategory::query()->create(['name' => 'Validation Category']);
        $category->machineTypes()->attach($machineType);
        $type = DesignType::query()->create([
            'design_category_id' => $category->id,
            'name' => 'Validation Design Type',
        ]);
        $seller = $this->verifiedSeller();
        Sanctum::actingAs($seller);

        $payload = [
            'machineId' => $machine->public_id,
            'categoryId' => $category->public_id,
            'designTypes' => [[
                'typeId' => $type->public_id,
                'specificationMode' => 'technical',
                'details' => [],
            ]],
        ];
        $expectedErrors = [
            'designTypes.0.details.nameOrNumber',
            'designTypes.0.details.stitchCount',
            'designTypes.0.details.needle',
            'designTypes.0.details.area',
            'designTypes.0.details.height',
            'designTypes.0.details.width',
        ];

        $this->postJson('/api/v1/designs', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Some details need your attention.')
            ->assertJsonValidationErrors($expectedErrors)
            ->assertJsonMissingValidationErrors('designTypes.0.details.image');

        $design = Design::query()->create([
            'user_id' => $seller->id,
            'machine_id' => $machine->id,
            'category_id' => $category->public_id,
            'title' => 'Existing design',
            'price_paise' => 0,
            'size' => '',
            'color' => '',
        ]);

        $this->postJson('/api/v1/designs/validate/'.$design->public_id, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('designTypes.0.details.stitchCount');
        $this->patchJson('/api/v1/designs/'.$design->public_id, $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Some details need your attention.')
            ->assertJsonValidationErrors($expectedErrors);

        $payload['designTypes'][0]['specificationMode'] = 'design_property';
        $payload['designTypes'][0]['details'] = ['nameOrNumber' => 'Property 1'];

        $this->postJson('/api/v1/designs', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('designTypes.0.details.image')
            ->assertJsonMissingValidationErrors([
                'designTypes.0.details.stitchCount',
                'designTypes.0.details.needle',
                'designTypes.0.details.area',
                'designTypes.0.details.height',
                'designTypes.0.details.width',
            ]);
    }

    public function test_category_types_and_file_type_work_without_machine_type_or_stitch_file(): void
    {
        $machine = Machine::query()->create([
            'public_id' => 'category-machine',
            'name' => 'Category Machine',
            'is_active' => true,
            'sort_order' => 1,
            'design_form_config' => [
                'machineType' => false,
                'stitchFiles' => false,
                'specificationFields' => [
                    'nameOrNumber' => true,
                    'stitchCount' => false,
                    'needle' => true,
                    'area' => false,
                    'height' => true,
                    'width' => false,
                    'required' => [
                        'nameOrNumber' => true,
                        'stitchCount' => false,
                        'needle' => false,
                        'area' => false,
                        'height' => false,
                        'width' => false,
                    ],
                ],
            ],
        ]);
        $machineType = MachineType::query()->create([
            'machine_id' => $machine->id,
            'public_id' => 'internal-type',
            'name' => 'Internal Type',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $category = DesignCategory::query()->create([
            'public_id' => 'saree',
            'name' => 'Saree',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $category->machineTypes()->attach($machineType);
        $designType = DesignType::query()->create([
            'public_id' => 'pallu',
            'design_category_id' => $category->id,
            'name' => 'Pallu',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $fileType = DesignFileType::query()->create([
            'public_id' => 'dst',
            'name' => 'DST',
            'extension' => 'dst',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $fileType->machines()->attach($machine);
        $user = $this->verifiedSeller();
        $preview = Upload::query()->create([
            'user_id' => $user->id,
            'disk' => 'public',
            'path' => 'previews/'.$user->public_id.'/preview.jpg',
            'kind' => 'photo',
            'original_name' => 'preview.jpg',
            'mime' => 'image/jpeg',
            'size_bytes' => 100,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/catalog/machines/'.$machine->public_id.'/categories')
            ->assertOk()
            ->assertJsonPath('data.0.id', $category->public_id);

        $this->postJson('/api/v1/designs', [
            'machineId' => $machine->public_id,
            'categoryId' => $category->public_id,
            'designTypes' => [[
                'typeId' => $designType->public_id,
                'details' => [
                    'nameOrNumber' => 'Pallu 101',
                ],
            ]],
            'designFileTypeId' => $fileType->public_id,
            'pricePaise' => 1000,
            'images' => [[
                'name' => 'preview.jpg',
                'uri' => app(UploadService::class)->publicUrl($preview),
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.machineId', $machine->public_id)
            ->assertJsonPath('data.machineTypeId', null)
            ->assertJsonPath('data.categoryId', $category->public_id)
            ->assertJsonPath('data.designFileTypeId', $fileType->public_id)
            ->assertJsonPath('data.hasFile', false)
            ->assertJsonPath('data.designTypes.0.typeId', $designType->public_id);

        $variant = Design::query()->firstOrFail()->variants()->firstOrFail();
        $this->assertSame('Pallu 101', $variant->name_or_number);
        $this->assertSame(0, $variant->stitch_count);
        $this->assertSame(0, $variant->needle);
        $this->assertEquals(0, $variant->area);
        $this->assertEquals(0, $variant->height);
        $this->assertEquals(0, $variant->width);
    }

    public function test_channel_recovery_is_machine_scoped_and_requires_apply(): void
    {
        $machine = Machine::create(['name' => 'Beads']);
        $other = Machine::create(['name' => 'Other']);
        $seller = User::factory()->create();
        $text = "Sequin Used: A-11937;B-11360;C-9067;D-2367;E-0;F-0;G-0;H-0\nBead Used: A-5996;B-264;C-0;D-0;E-0;F-0;G-0;H-0";
        $variants = [];
        foreach ([$machine, $other] as $item) {
            $design = Design::create([
                'user_id' => $seller->id, 'machine_id' => $item->id, 'title' => 'Test',
                'price_paise' => 0, 'size' => '', 'color' => '',
            ]);
            $variants[] = $design->variants()->create([
                'specification_mode' => 'design_property', 'name_or_number' => 'S-1',
                'machine_screen_data' => ['values' => ['rawVisibleText' => $text]],
            ]);
        }
        [$variant, $unrelated] = $variants;
        $variant->update(['machine_screen_data' => ['values' => ['rawVisibleText' => str_replace("\n", '\n', $text)]]]);
        $args = ['machine' => $machine->public_id];
        $this->artisan('designs:recover-channels', $args + ['--design' => $unrelated->design->public_id, '--apply' => true])
            ->expectsOutputToContain('Checked 0 variants')->assertSuccessful();
        $this->artisan('designs:recover-channels', $args)->assertSuccessful();
        $this->assertArrayNotHasKey('sequinUsed', $variant->refresh()->machine_screen_data['values']);
        $this->artisan('designs:recover-channels', $args + ['--design' => $variant->design->public_id, '--apply' => true])->assertSuccessful();
        $values = $variant->refresh()->machine_screen_data['values'];
        $this->assertSame(34731, array_sum($values['sequinUsed']));
        $this->assertSame(6260, array_sum($values['beadUsed']));
        $this->assertSame(0, $values['beadUsed']['H']);
        $this->assertArrayNotHasKey('sequinUsed', $unrelated->refresh()->machine_screen_data['values']);
        $this->artisan('designs:recover-channels', $args + ['--apply' => true])
            ->expectsOutputToContain('Updated: 0')->assertSuccessful();
    }

    public function test_machine_can_require_one_image_for_each_design_type(): void
    {
        $machine = Machine::query()->create([
            'name' => 'Variant image machine',
            'design_form_config' => [
                'machineType' => false,
                'category' => true,
                'designTypes' => true,
                'designSpecifications' => true,
                'sequenceType' => false,
                'designFileType' => false,
                'previewImages' => false,
                'stitchFiles' => false,
                'pricing' => false,
                'specificationFields' => [
                    'image' => true,
                    'nameOrNumber' => false,
                    'stitchCount' => false,
                    'needle' => false,
                    'area' => false,
                    'height' => false,
                    'width' => false,
                    'sequinUsed' => false,
                    'beadUsed' => false,
                    'required' => ['image' => true],
                ],
            ],
        ]);
        $machineType = MachineType::query()->create(['machine_id' => $machine->id, 'name' => 'Internal']);
        $category = DesignCategory::query()->create(['name' => 'Saree']);
        $category->machineTypes()->attach($machineType);
        $type = DesignType::query()->create(['design_category_id' => $category->id, 'name' => 'Pallu']);
        $user = $this->verifiedSeller();
        $image = Upload::query()->create([
            'user_id' => $user->id,
            'disk' => 'public',
            'path' => 'previews/'.$user->public_id.'/pallu.jpg',
            'kind' => 'photo',
            'original_name' => 'pallu.jpg',
            'mime' => 'image/jpeg',
            'size_bytes' => 100,
        ]);
        Sanctum::actingAs($user);

        $payload = [
            'machineId' => $machine->public_id,
            'categoryId' => $category->public_id,
            'designTypes' => [[
                'typeId' => $type->public_id,
                'specificationMode' => 'design_property',
                'details' => ['removeImage' => false],
            ]],
        ];

        $this->postJson('/api/v1/designs', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('designTypes.0.details.image');

        $payload['designTypes'][0]['details']['image'] = [
            'name' => 'pallu.jpg',
            'uri' => 'pending-upload',
        ];
        $this->postJson('/api/v1/designs/validate', $payload)->assertOk();
        $this->postJson('/api/v1/designs', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('designTypes.0.details.image');
        $payload['designTypes'][0]['details']['image'] = [
            'name' => 'pallu.jpg',
            'uri' => app(UploadService::class)->publicUrl($image),
        ];
        $payload['designTypes'][0]['details']['machineScreenData'] = [
            'model' => 'gemini-test',
            'sourceFileName' => 'pallu.jpg',
            'extractedAt' => now()->toIso8601String(),
            'values' => [
                'currentStitchCount' => 1200,
                'totalStitchCount' => 15482,
                'needle' => 7,
                'areaMm' => 36.5,
                'heightMm' => 230,
                'widthMm' => 150.5,
                'sequinUsed' => ['A' => 11937, 'B' => 11360, 'C' => 9067, 'D' => 2367, 'E' => 0, 'F' => 0, 'G' => 0, 'H' => 0],
                'beadUsed' => ['A' => 5996, 'B' => 264],
                'rawVisibleText' => 'Stitches 1,200 / 15,482',
                'warnings' => [],
                'confidence' => 0.98,
            ],
        ];

        $response = $this->postJson('/api/v1/designs', $payload)
            ->assertCreated()
            ->assertJsonPath('data.designTypes.0.specificationMode', 'design_property')
            ->assertJsonPath('data.designTypes.0.details.image.name', 'pallu.jpg')
            ->assertJsonPath('data.designTypes.0.details.machineScreenData.values.totalStitchCount', 15482)
            ->assertJsonPath('data.designTypes.0.details.machineScreenData.values.sequinUsed.A', 11937)
            ->assertJsonPath('data.designTypes.0.details.machineScreenData.values.sequinUsed.H', 0)
            ->assertJsonPath('data.designTypes.0.details.machineScreenData.values.beadUsed.A', 5996)
            ->assertJsonPath('data.designTypes.0.details.stitchCount', 15482)
            ->assertJsonPath('data.designTypes.0.details.needle', 7)
            ->assertJsonPath('data.designTypes.0.details.area', '36.50')
            ->assertJsonPath('data.designTypes.0.details.height', '230.00')
            ->assertJsonPath('data.designTypes.0.details.width', '150.50');

        $variant = Design::query()->firstOrFail()->variants()->firstOrFail();
        $this->assertSame(15482, $variant->stitch_count);
        $this->assertSame(11937, $variant->machine_screen_data['values']['sequinUsed']['A']);
        $this->assertSame(264, $variant->machine_screen_data['values']['beadUsed']['B']);
        $this->assertSame(7, $variant->needle);
        $this->assertEquals(36.5, $variant->area);
        $this->assertEquals(230, $variant->height);
        $this->assertEquals(150.5, $variant->width);

        $payload['designTypes'][0]['details']['machineScreenData']['values']['totalStitchCount'] = 16000;
        $payload['designTypes'][0]['details']['machineScreenData']['values']['heightMm'] = 240;

        $this->patchJson('/api/v1/designs/'.$response->json('data.id'), $payload)
            ->assertOk()
            ->assertJsonPath('data.designTypes.0.details.stitchCount', 16000)
            ->assertJsonPath('data.designTypes.0.details.machineScreenData.values.beadUsed.B', 264)
            ->assertJsonPath('data.designTypes.0.details.height', '240.00');

        $variant = Design::query()->firstOrFail()->variants()->firstOrFail();
        $this->assertSame(16000, $variant->stitch_count);
        $this->assertEquals(240, $variant->height);
    }
}
