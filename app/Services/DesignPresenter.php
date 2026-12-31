<?php

namespace App\Services;

use App\Models\Design;
use App\Models\DesignCategory;
use App\Models\DesignVariant;
use App\Models\User;
use App\Support\MachineScreenSpecifications;
use Illuminate\Support\Facades\Storage;

class DesignPresenter
{
    public function __construct(
        private readonly PurchaseAccessService $access,
        private readonly ImageThumbnailService $thumbnails,
    ) {}

    public function forUser(Design $design, ?User $viewer): array
    {
        $design->loadMissing(['owner', 'type.category', 'machine', 'machineType.machine', 'fileType', 'variants.type']);
        $canAccessFile = $viewer !== null && $this->access->canDownloadStitch($viewer, $design);
        $isOwner = $viewer !== null && $design->user_id === $viewer->id;
        $images = $this->images($design, $canAccessFile, $isOwner);
        $files = $this->files($design, $canAccessFile);
        $formCategory = $design->category_id === null
            ? null
            : DesignCategory::query()->where('public_id', $design->category_id)->first();
        $machine = $design->machine ?? $design->machineType?->machine;

        $payload = [
            'id' => $design->public_id,
            'machineId' => $design->machine?->public_id ?? $design->machineType?->machine?->public_id,
            'machineTypeId' => $design->machine_type_id,
            'title' => $design->title,
            'typeId' => $design->type?->public_id ?? $design->category_id,
            'typeName' => $design->type?->name ?? $formCategory?->name,
            'designFileTypeId' => $design->fileType?->public_id,
            'designFileTypeName' => $design->fileType?->name,
            'designFileExtension' => $design->fileType?->extension,
            'categoryId' => $design->category_id ?? $design->type?->category?->public_id,
            'categoryName' => $formCategory?->name ?? $design->type?->category?->name,
            'showPrice' => $design->show_price,
            'publishDate' => $design->publish_date?->format('Y-m-d'),
            'publicationStatus' => $design->publication_status ?? Design::PUBLICATION_PUBLISHED,
            'pricePaise' => $design->price_paise,
            'sequenceType' => $design->sequence_type,
            'measurementUnit' => 'mm',
            'designTypes' => $this->designTypes($design),
            'details' => $this->detailsWithoutSequenceType($design->details ?? $this->legacyDetails($design)),
            'images' => $images,
            'files' => $files,
            'size' => $design->size,
            'color' => $design->color,
            'imageUri' => $images[0]['uri'] ?? $this->previewUrl($design),
            'fileName' => $design->file_name,
            'displayName' => $design->display_name,
            'fileUri' => $files[0]['uri'] ?? null,
            'hasFile' => $design->stitch_path !== null,
            'createdAt' => $design->created_at?->utc()->toIso8601String(),
            'sellerName' => $design->owner?->name,
            'sellerAvatarUri' => $design->owner?->avatar_path === null
                ? null
                : Storage::disk('public')->url($design->owner->avatar_path),
            'ownerKey' => $viewer === null ? null : $design->owner?->ownerKey(),
        ];

        return $payload;
    }

    public function previewUrl(Design $design): ?string
    {
        if ($design->preview_path === null) {
            return null;
        }

        return Storage::disk('public')->url($design->preview_path);
    }

    public function stitchReferenceUrl(Design $design, int $fileIndex = 0): ?string
    {
        if ($design->stitch_path === null) {
            return null;
        }

        $url = url('/api/v1/designs/'.$design->public_id.'/download');

        return $fileIndex === 0 ? $url : $url.'?file='.$fileIndex;
    }

    private function images(Design $design, bool $canDownloadOriginal, bool $isOwner): array
    {
        if (is_array($design->images) && $design->images !== []) {
            return collect($design->images)->map(fn (array $image, int $index) => [
                'name' => $image['name'],
                'uri' => Storage::disk('public')->url($image['watermarkedPath'] ?? $image['path']),
                'sourceUri' => $isOwner ? Storage::disk('public')->url($image['path']) : null,
                'thumbnailUri' => $this->thumbnails->url($image['watermarkedPath'] ?? $image['path']),
                'isWatermarked' => filled($image['watermarkedPath'] ?? null),
                'downloadUri' => $canDownloadOriginal
                    ? url("/api/v1/designs/{$design->public_id}/images/{$index}/download")
                    : null,
            ])->values()->all();
        }

        if ($design->preview_path === null) {
            return [];
        }

        return [[
            'name' => basename($design->preview_path),
            'uri' => $this->previewUrl($design),
            'sourceUri' => $isOwner ? $this->previewUrl($design) : null,
            'thumbnailUri' => $this->thumbnails->url($design->preview_path),
            'isWatermarked' => false,
            'downloadUri' => $canDownloadOriginal
                ? url("/api/v1/designs/{$design->public_id}/images/0/download")
                : null,
        ]];
    }

    private function files(Design $design, bool $canAccessFile): array
    {
        if (is_array($design->files) && $design->files !== []) {
            return collect($design->files)->map(fn (array $file, int $index) => [
                'name' => $file['name'],
                'displayName' => $design->displayNameFor($file['name']),
                'uri' => $canAccessFile ? $this->stitchReferenceUrl($design, $index) : null,
            ])->values()->all();
        }

        if ($design->stitch_path === null) {
            return [];
        }

        return [[
            'name' => $design->file_name ?? 'design.dst',
            'displayName' => $design->displayNameFor($design->file_name ?? 'design.dst'),
            'uri' => $canAccessFile ? $this->stitchReferenceUrl($design) : null,
        ]];
    }

    private function legacyDetails(Design $design): array
    {
        return [[
            'names' => [$design->title],
            'stitch' => '',
            'needle' => 0,
            'area' => $design->size,
            'height' => '',
            'width' => '',
        ]];
    }

    private function designTypes(Design $design): array
    {
        if ($design->variants->isNotEmpty()) {
            $config = ($design->machine ?? $design->machineType?->machine)?->normalizedDesignFormConfig();
            $fields = ($config['designSpecifications'] ?? false) ? $config['specificationFields'] : null;

            return $design->variants
                ->sortBy('sort_order')
                ->values()
                ->map(fn ($variant) => [
                    'typeId' => $variant->type?->public_id,
                    'typeName' => $variant->type?->name ?? $variant->custom_type_name,
                    'customTypeName' => $variant->custom_type_name,
                    'isCustom' => $variant->design_type_id === null,
                    'specificationMode' => $variant->specification_mode ?? 'technical',
                    'details' => [
                        'image' => $this->variantImage($variant),
                        'machineScreenData' => MachineScreenSpecifications::enabledChannels($variant->machine_screen_data, $fields),
                        'nameOrNumber' => $variant->name_or_number,
                        'stitchCount' => $variant->stitch_count,
                        'needle' => $variant->needle,
                        'area' => $variant->area,
                        'height' => $variant->height,
                        'width' => $variant->width,
                    ],
                ])->all();
        }

        if ($design->type === null) {
            return [];
        }

        $details = ($design->details ?? $this->legacyDetails($design))[0] ?? [];

        return [[
            'typeId' => $design->type->public_id,
            'typeName' => $design->type->name,
            'specificationMode' => 'technical',
            'details' => [
                'image' => null,
                'machineScreenData' => null,
                'nameOrNumber' => $details['names'][0] ?? $design->title,
                'stitchCount' => is_numeric($details['stitch'] ?? null) ? (int) $details['stitch'] : 0,
                'needle' => (int) ($details['needle'] ?? 0),
                'area' => $details['area'] ?? 0,
                'height' => $details['height'] ?? 0,
                'width' => $details['width'] ?? 0,
            ],
        ]];
    }

    private function variantImage(DesignVariant $variant): ?array
    {
        if (blank($variant->image_path)) {
            return null;
        }

        return [
            'name' => $variant->image_name ?? basename($variant->image_path),
            'uri' => Storage::disk('public')->url($variant->image_path),
            'thumbnailUri' => $this->thumbnails->url($variant->image_path),
        ];
    }

    private function detailsWithoutSequenceType(array $details): array
    {
        return collect($details)->map(function (array $detail) {
            unset($detail['sequenceType']);

            return $detail;
        })->values()->all();
    }

    public function signedStitchDownload(Design $design): ?array
    {
        if ($design->stitch_path === null) {
            return null;
        }

        $expiresAt = now()->addMinutes((int) config('designhub.download_url_ttl_minutes'));

        return [
            'url' => Storage::disk('local')->temporaryUrl(
                $design->stitch_path,
                $expiresAt,
                ['ResponseContentDisposition' => 'attachment; filename="'.($design->file_name ?? 'design.dst').'"']
            ),
            'fileName' => $design->file_name ?? 'design.dst',
            'expiresAt' => $expiresAt->utc()->toIso8601String(),
        ];
    }
}
