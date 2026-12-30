<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CatalogPackageController;
use App\Http\Controllers\Api\V1\ContactUsController;
use App\Http\Controllers\Api\V1\CreatorSettlementDocumentController;
use App\Http\Controllers\Api\V1\DesignController;
use App\Http\Controllers\Api\V1\DesignImageSearchController;
use App\Http\Controllers\Api\V1\DesignReportController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\FolderController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\MachineScreenExtractionController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProfileContactController;
use App\Http\Controllers\Api\V1\SellerKycController;
use App\Http\Controllers\Api\V1\SellerPayoutChangeRequestController;
use App\Http\Controllers\Api\V1\SellerPricingController;
use App\Http\Controllers\Api\V1\SellerWalletController;
use App\Http\Controllers\Api\V1\SellerWithdrawalController;
use App\Http\Controllers\Api\V1\SiteConfigurationController;
use App\Http\Controllers\Api\V1\TaxDocumentController;
use App\Http\Controllers\Api\V1\UploadController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('site-icon', [SiteConfigurationController::class, 'icon'])->name('site-icon');
    Route::post('auth/request-otp', [AuthController::class, 'requestOtp']);
    Route::post('auth/verify-otp', [AuthController::class, 'verifyOtp']);
    Route::get('auth/register/machines', [AuthController::class, 'registrationMachines']);

    Route::post('payments/webhook', [PaymentController::class, 'webhook']);

    Route::get('files/stitch/{design}', [DesignController::class, 'streamStitch'])
        ->name('files.stitch')
        ->middleware('signed');
    Route::get('files/design-images/{designId}/{imageIndex}', [DesignController::class, 'streamImage'])
        ->name('files.design-images')
        ->middleware('signed');
    Route::get('files/folders/{folderId}/{fileId}/preview', [FolderController::class, 'streamPreview'])
        ->name('files.folders.preview')
        ->middleware('signed');
    Route::get('files/folders/{folderId}/download', [FolderController::class, 'streamDownload'])
        ->name('files.folders.download')
        ->middleware('signed');
    Route::get('files/catalogs/{catalogId}/{fileId}/preview', [CatalogPackageController::class, 'streamPreview'])
        ->name('files.catalogs.preview')
        ->middleware('signed');
    Route::get('files/catalogs/{catalogId}/download', [CatalogPackageController::class, 'streamDownload'])
        ->name('files.catalogs.download')
        ->middleware('signed');
    Route::get('files/invoices/{document}', [TaxDocumentController::class, 'stream'])
        ->name('files.invoices')
        ->middleware('signed');
    Route::get('files/creator-settlements/{document}', [CreatorSettlementDocumentController::class, 'stream'])
        ->name('files.creator-settlements')
        ->middleware('signed');

    Route::middleware('optional.sanctum')->group(function () {
        Route::get('site-configuration', [SiteConfigurationController::class, 'show']);
        Route::get('contact-us', [ContactUsController::class, 'show']);
        Route::get('home', [HomeController::class, 'index'])->name('home');
        Route::get('catalog/categories', [CatalogController::class, 'categories']);
        Route::get('catalog/browse-filters', [CatalogController::class, 'browseFilters']);
        Route::get('catalog/design-options', [CatalogController::class, 'designOptions']);
        Route::get('catalog/design-file-types', [CatalogController::class, 'designFileTypes']);
        Route::get('catalog/machines', [CatalogController::class, 'machines']);
        Route::get('catalog/machines/{machineId}/machine-types', [CatalogController::class, 'machineTypes']);
        Route::get('catalog/machines/{machineId}/categories', [CatalogController::class, 'machineCategories']);
        Route::get('catalog/machines/{machineId}/design-file-types', [CatalogController::class, 'machineDesignFileTypes']);
        Route::get('catalog/machine-types/{machineTypeId}/categories', [CatalogController::class, 'machineTypeCategories']);
        Route::get('catalog/categories/{categoryId}/types', [CatalogController::class, 'categoryTypes']);

        Route::get('designs', [DesignController::class, 'index'])->name('designs.index');
        Route::get('designs/{designId}', [DesignController::class, 'show']);
        Route::get('folders', [FolderController::class, 'index'])->name('folders.index');
        Route::get('folders/{folderId}', [FolderController::class, 'show'])->name('folders.show');
        Route::get('catalogs', [CatalogPackageController::class, 'index'])->name('catalogs.index');
        Route::get('catalogs/{catalogId}', [CatalogPackageController::class, 'show'])->name('catalogs.show');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::put('users/me/device-token', [DeviceTokenController::class, 'store']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('notifications/{notificationId}/read', [NotificationController::class, 'markRead']);
        Route::delete('notifications/{notificationId}', [NotificationController::class, 'destroy']);

        Route::get('users/me', [UserController::class, 'me']);
        Route::get('users/me/machines', [UserController::class, 'machinePreferences']);
        Route::put('users/me/machines', [UserController::class, 'updateMachinePreferences']);
        Route::post('users/me', [UserController::class, 'update']);
        Route::patch('users/me', [UserController::class, 'update']);
        Route::delete('users/me', [UserController::class, 'destroyAccount']);
        Route::post('users/me/contact/request-otp', [ProfileContactController::class, 'requestOtp']);
        Route::post('users/me/contact/verify-otp', [ProfileContactController::class, 'verifyOtp']);
        Route::get('users/me/designs', [UserController::class, 'myDesigns']);
        Route::get('users/me/folders', [UserController::class, 'myFolders']);
        Route::get('users/me/catalogs', [UserController::class, 'myCatalogs']);
        Route::get('users/me/purchases', [UserController::class, 'purchases']);
        Route::get('users/me/invoices', [TaxDocumentController::class, 'index']);
        Route::get('users/me/invoices/{documentId}', [TaxDocumentController::class, 'show']);
        Route::post('users/me/invoices/{documentId}/download', [TaxDocumentController::class, 'download']);
        Route::get('users/me/saved-designs', [UserController::class, 'savedDesigns']);
        Route::put('users/me/saved-designs/{designId}', [UserController::class, 'saveDesign']);
        Route::delete('users/me/saved-designs/{designId}', [UserController::class, 'unsaveDesign']);

        Route::post('designs/search-by-image', DesignImageSearchController::class)
            ->name('designs.search-by-image');
        Route::post('designs/extract-machine-screen', MachineScreenExtractionController::class)
            ->name('designs.extract-machine-screen');
        Route::post('designs', [DesignController::class, 'store']);
        Route::post('designs/validate/{designId?}', [DesignController::class, 'validateBeforeUpload'])
            ->name('designs.validate-before-upload');
        Route::post('designs/{designId}/publish', [DesignController::class, 'publish']);
        Route::patch('designs/{designId}', [DesignController::class, 'update']);
        Route::delete('designs/{designId}', [DesignController::class, 'destroy']);
        Route::post('designs/{designId}/download', [DesignController::class, 'download']);
        Route::post('designs/{designId}/images/{imageIndex}/download', [DesignController::class, 'downloadImage']);
        Route::post('designs/{designId}/reports', [DesignReportController::class, 'store'])
            ->middleware('throttle:design-reports')
            ->name('designs.reports.store');

        Route::post('folders', [FolderController::class, 'store'])->name('folders.store');
        Route::post('folders/{folderId}/download', [FolderController::class, 'download']);
        Route::post('catalogs', [CatalogPackageController::class, 'store'])->name('catalogs.store');
        Route::post('catalogs/{catalogId}/download', [CatalogPackageController::class, 'download']);

        Route::post('uploads', [UploadController::class, 'store']);

        Route::get('purchases/designs/{designId}', [PaymentController::class, 'purchaseStatus']);
        Route::get('purchases/folders/{folderId}', [PaymentController::class, 'folderPurchaseStatus']);
        Route::get('purchases/catalogs/{catalogId}', [PaymentController::class, 'catalogPurchaseStatus']);
        Route::get('payments/checkout-preview', [PaymentController::class, 'checkoutPreview']);
        Route::post('payments/orders', [PaymentController::class, 'createOrder']);
        Route::post('payments/verify', [PaymentController::class, 'verify']);

        Route::get('seller/pricing-preview', [SellerPricingController::class, 'preview']);
        Route::post('seller/pricing-preview', [SellerPricingController::class, 'preview']);

        Route::get('seller/wallet', [SellerWalletController::class, 'show'])
            ->middleware('permission:wallet.view_own');
        Route::get('seller/earnings', [SellerWalletController::class, 'earnings'])
            ->middleware('permission:earnings.view_own');
        Route::get('seller/transactions', [SellerWalletController::class, 'transactions'])
            ->middleware('permission:ledger.view_own');
        Route::get('seller/transactions/pdf', [SellerWalletController::class, 'ledgerPdf'])
            ->middleware('permission:ledger.view_own');
        Route::get('seller/settlement-documents', [CreatorSettlementDocumentController::class, 'index']);
        Route::get('seller/settlement-documents/{documentId}', [CreatorSettlementDocumentController::class, 'show']);
        Route::post('seller/settlement-documents/{documentId}/download', [CreatorSettlementDocumentController::class, 'download']);
        Route::get('seller/withdrawals', [SellerWithdrawalController::class, 'index'])
            ->middleware('permission:withdrawals.view_own');
        Route::post('seller/withdrawals', [SellerWithdrawalController::class, 'store'])
            ->middleware('permission:withdrawals.create_own');
        Route::get('seller/withdrawals/{withdrawalId}', [SellerWithdrawalController::class, 'show'])
            ->middleware('permission:withdrawals.view_own');
        Route::post('seller/withdrawals/{withdrawalId}/cancel', [SellerWithdrawalController::class, 'cancel'])
            ->middleware('permission:withdrawals.cancel_own');
        Route::get('seller/kyc', [SellerKycController::class, 'show']);
        Route::put('seller/kyc', [SellerKycController::class, 'update']);
        Route::put('seller/kyc/sections/{section}', [SellerKycController::class, 'updateSection']);
        Route::post('seller/kyc/submit', [SellerKycController::class, 'submit']);
        Route::post('seller/kyc/declaration', [SellerKycController::class, 'signDeclaration']);
        Route::get('seller/kyc/declaration/signature/preview', [SellerKycController::class, 'previewDeclaration']);
        Route::post('seller/kyc/documents', [SellerKycController::class, 'uploadDocument']);
        Route::get('seller/kyc/documents/{documentId}/preview', [SellerKycController::class, 'previewDocument']);
        Route::delete('seller/kyc/documents/{documentId}', [SellerKycController::class, 'deleteDocument']);
        Route::post('seller/kyc/invoice-authorization/signature', [SellerKycController::class, 'uploadInvoiceAuthorizationSignature']);
        Route::get('seller/kyc/invoice-authorization/signature/preview', [SellerKycController::class, 'previewInvoiceAuthorizationSignature']);
        Route::delete('seller/kyc/invoice-authorization/signature', [SellerKycController::class, 'deleteInvoiceAuthorizationSignature']);
        Route::get('seller/payout-account', [SellerPayoutChangeRequestController::class, 'show']);
        Route::post('seller/payout-account/change-request', [SellerPayoutChangeRequestController::class, 'store']);
        Route::delete('seller/payout-account/change-request', [SellerPayoutChangeRequestController::class, 'destroy']);
    });
});
