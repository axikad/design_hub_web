<?php

use App\Http\Controllers\Admin\CatalogAdminController;
use App\Http\Controllers\Admin\CategoryAdminController;
use App\Http\Controllers\Admin\ContactUsSettingController;
use App\Http\Controllers\Admin\ContentPageAdminController;
use App\Http\Controllers\Admin\CreatorSettlementDocumentAdminController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DesignAdminController;
use App\Http\Controllers\Admin\DesignFileInspectorController;
use App\Http\Controllers\Admin\DesignFileTypeAdminController;
use App\Http\Controllers\Admin\DesignReportAdminController;
use App\Http\Controllers\Admin\FolderAdminController;
use App\Http\Controllers\Admin\GstinVerifierController;
use App\Http\Controllers\Admin\MachineAdminController;
use App\Http\Controllers\Admin\MachineScreenExtractorController;
use App\Http\Controllers\Admin\MachineTypeAdminController;
use App\Http\Controllers\Admin\NotificationAdminController;
use App\Http\Controllers\Admin\PurchaseAdminController;
use App\Http\Controllers\Admin\RoleAdminController;
use App\Http\Controllers\Admin\SellerKycAdminController;
use App\Http\Controllers\Admin\SellerPaymentSettingController;
use App\Http\Controllers\Admin\RazorpaySettingController;
use App\Http\Controllers\Admin\SellerPayoutChangeRequestAdminController;
use App\Http\Controllers\Admin\SellerWalletController;
use App\Http\Controllers\Admin\SettlementEarningController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Http\Controllers\Admin\TypeAdminController;
use App\Http\Controllers\Admin\UserAdminController;
use App\Http\Controllers\Admin\WithdrawalAdminController;
use App\Http\Controllers\ContentPageController;
use Illuminate\Support\Facades\Route;

Route::get('legal/terms', [ContentPageController::class, 'show'])
    ->defaults('slug', 'terms-and-conditions')
    ->name('content.terms');
Route::get('legal/privacy', [ContentPageController::class, 'show'])
    ->defaults('slug', 'privacy-policy')
    ->name('content.privacy');
Route::get('legal/refund', [ContentPageController::class, 'show'])
    ->defaults('slug', 'refund-policy')
    ->name('content.refund');
Route::get('about', [ContentPageController::class, 'show'])
    ->defaults('slug', 'about-app')
    ->name('content.about');

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('dashboard', DashboardController::class)
        ->middleware('permission:dashboard.read')
        ->name('dashboard');

    Route::get('admin/wallet', [SellerWalletController::class, 'index'])
        ->middleware('permission:wallet.view_own')
        ->name('admin.wallet.index');
    Route::post('admin/wallet/withdrawals', [SellerWalletController::class, 'store'])
        ->middleware('permission:withdrawals.create_own')
        ->name('admin.wallet.withdrawals.store');
    Route::post('admin/wallet/withdrawals/{withdrawal}/cancel', [SellerWalletController::class, 'cancel'])
        ->middleware('permission:withdrawals.cancel_own')
        ->name('admin.wallet.withdrawals.cancel');

    Route::get('admin/settings/site', [SiteSettingController::class, 'edit'])
        ->middleware('permission:branding.read')
        ->name('admin.settings.site.edit');
    Route::post('admin/settings/site', [SiteSettingController::class, 'update'])
        ->middleware('permission:branding.update')
        ->name('admin.settings.site.update');
    Route::post('admin/settings/site/kyc-alerts', [SiteSettingController::class, 'updateKycAlerts'])
        ->middleware('permission:branding.update')
        ->name('admin.settings.site.kyc-alerts');
    Route::post('admin/settings/site/kyc-alerts/test', [SiteSettingController::class, 'testKycAlert'])
        ->middleware(['permission:branding.update', 'throttle:5,1'])
        ->name('admin.settings.site.kyc-alerts.test');
    Route::post('admin/settings/site/seller-approval/test', [SiteSettingController::class, 'testSellerApproval'])
        ->middleware(['permission:branding.update', 'throttle:5,1'])
        ->name('admin.settings.site.seller-approval.test');

    Route::get('admin/notifications', [NotificationAdminController::class, 'index'])
        ->middleware('permission:branding.read')
        ->name('admin.notifications.index');
    Route::post('admin/notifications/settings', [NotificationAdminController::class, 'updateSettings'])
        ->middleware('permission:branding.update')
        ->name('admin.notifications.settings.update');
    Route::post('admin/notifications/test', [NotificationAdminController::class, 'sendTest'])
        ->middleware('permission:branding.update')
        ->name('admin.notifications.test');
    Route::put('admin/notifications/templates/{notificationTemplate}', [NotificationAdminController::class, 'updateTemplate'])
        ->middleware('permission:branding.update')
        ->name('admin.notifications.templates.update');

    Route::get('admin/design-reports', [DesignReportAdminController::class, 'index'])
        ->middleware('permission:design_reports.read')
        ->name('admin.design-reports.index');
    Route::patch('admin/design-reports/{designReport}', [DesignReportAdminController::class, 'update'])
        ->middleware('permission:design_reports.manage')
        ->name('admin.design-reports.update');

    Route::get('admin/settings/seller-payments', [SellerPaymentSettingController::class, 'edit'])
        ->middleware('permission:seller_payments.read')
        ->name('admin.settings.seller-payments.edit');
    Route::put('admin/settings/seller-payments', [SellerPaymentSettingController::class, 'update'])
        ->middleware('permission:seller_payments.update')
        ->name('admin.settings.seller-payments.update');
    Route::post('admin/settings/seller-payments/razorpay', [RazorpaySettingController::class, 'update'])
        ->middleware(['permission:seller_payments.update', 'throttle:10,1'])
        ->name('admin.settings.seller-payments.razorpay');
    Route::delete('admin/settings/seller-payments/test-transactions', [SellerPaymentSettingController::class, 'resetTestTransactions'])
        ->middleware('permission:seller_payments.update')
        ->name('admin.settings.seller-payments.test-transactions.destroy');
    Route::get('admin/settlement-earnings', [SettlementEarningController::class, 'index'])
        ->middleware('permission:seller_payments.read')
        ->name('admin.settlement-earnings.index');
    Route::get('admin/creator-settlements', [CreatorSettlementDocumentAdminController::class, 'index'])
        ->middleware('permission:seller_payments.read')
        ->name('admin.creator-settlements.index');
    Route::get('admin/creator-settlements/{document}', [CreatorSettlementDocumentAdminController::class, 'show'])
        ->middleware('permission:seller_payments.read')
        ->name('admin.creator-settlements.show');
    Route::get('admin/creator-settlements/{document}/download', [CreatorSettlementDocumentAdminController::class, 'download'])
        ->middleware('permission:seller_payments.read')
        ->name('admin.creator-settlements.download');
    Route::post('admin/creator-settlements/{document}/approve', [CreatorSettlementDocumentAdminController::class, 'approve'])
        ->middleware('permission:seller_payments.update')
        ->name('admin.creator-settlements.approve');
    Route::post('admin/creator-settlements/{document}/retry', [CreatorSettlementDocumentAdminController::class, 'retry'])
        ->middleware('permission:seller_payments.update')
        ->name('admin.creator-settlements.retry');
    Route::get('admin/seller-kyc', [SellerKycAdminController::class, 'index'])->middleware('permission:seller_kyc.read')->name('admin.seller-kyc.index');
    Route::get('admin/seller-kyc/documents/{document}/preview', [SellerKycAdminController::class, 'previewDocument'])->middleware('permission:seller_kyc.read')->name('admin.seller-kyc.documents.preview');
    Route::get('admin/seller-kyc/documents/{document}/download', [SellerKycAdminController::class, 'downloadDocument'])->middleware('permission:seller_kyc.read')->name('admin.seller-kyc.documents.download');
    Route::get('admin/seller-kyc/{sellerKyc}/invoice-authorization/signature', [SellerKycAdminController::class, 'previewInvoiceAuthorizationSignature'])->middleware('permission:seller_kyc.read')->name('admin.seller-kyc.invoice-authorization.signature');
    Route::get('admin/seller-kyc/{sellerKyc}/declaration/signature', [SellerKycAdminController::class, 'previewDeclaration'])->middleware('permission:seller_kyc.read')->name('admin.seller-kyc.declaration.signature');
    Route::post('admin/seller-kyc/{sellerKyc}/declaration/reset', [SellerKycAdminController::class, 'resetDeclaration'])->middleware('permission:seller_kyc.update')->name('admin.seller-kyc.declaration.reset');
    Route::get('admin/seller-kyc/{sellerKyc}', [SellerKycAdminController::class, 'show'])->middleware('permission:seller_kyc.read')->name('admin.seller-kyc.show');
    Route::put('admin/seller-kyc/{sellerKyc}/review', [SellerKycAdminController::class, 'review'])->middleware('permission:seller_kyc.update')->name('admin.seller-kyc.review');
    Route::patch('admin/seller-kyc/{sellerKyc}/sections/{section}', [SellerKycAdminController::class, 'correctSection'])
        ->whereIn('section', ['identity', 'address', 'bank', 'gst'])
        ->middleware('permission:seller_kyc.update')->name('admin.seller-kyc.sections.correct');
    Route::put('admin/seller-kyc/{sellerKyc}/sections/{section}', [SellerKycAdminController::class, 'reviewSection'])->middleware('permission:seller_kyc.update')->name('admin.seller-kyc.sections.review');
    Route::get('admin/payout-change-requests/{payoutChangeRequest}/proof', [SellerPayoutChangeRequestAdminController::class, 'preview'])->middleware('permission:seller_kyc.read')->name('admin.payout-change-requests.proof');
    Route::put('admin/payout-change-requests/{payoutChangeRequest}/approve', [SellerPayoutChangeRequestAdminController::class, 'approve'])->middleware('permission:seller_kyc.update')->name('admin.payout-change-requests.approve');
    Route::put('admin/payout-change-requests/{payoutChangeRequest}/reject', [SellerPayoutChangeRequestAdminController::class, 'reject'])->middleware('permission:seller_kyc.update')->name('admin.payout-change-requests.reject');
    Route::post('admin/settings/seller-payments/earnings/process-all-now', [SellerPaymentSettingController::class, 'processAllNow'])
        ->middleware('permission:seller_payments.update')
        ->name('admin.settings.seller-payments.earnings.process-all-now');
    Route::post('admin/settings/seller-payments/earnings/{earning:public_id}/process-now', [SellerPaymentSettingController::class, 'processNow'])
        ->middleware('permission:seller_payments.update')
        ->name('admin.settings.seller-payments.earnings.process-now');

    Route::get('admin/content-pages', [ContentPageAdminController::class, 'index'])
        ->middleware('permission:branding.read')
        ->name('admin.content-pages.index');
    Route::put('admin/content-pages/{contentPage}', [ContentPageAdminController::class, 'update'])
        ->middleware('permission:branding.update')
        ->name('admin.content-pages.update');

    Route::get('admin/settings/contact-us', [ContactUsSettingController::class, 'edit'])
        ->middleware('permission:branding.read')
        ->name('admin.settings.contact-us.edit');
    Route::put('admin/settings/contact-us', [ContactUsSettingController::class, 'update'])
        ->middleware('permission:branding.update')
        ->name('admin.settings.contact-us.update');

    Route::get('admin/roles', [RoleAdminController::class, 'index'])
        ->middleware('permission:roles.read')
        ->name('admin.roles.index');
    Route::post('admin/roles', [RoleAdminController::class, 'store'])
        ->middleware('permission:roles.create')
        ->name('admin.roles.store');
    Route::put('admin/roles/{role}/permissions', [RoleAdminController::class, 'updatePermissions'])
        ->middleware('permission:roles.assign_permissions')
        ->name('admin.roles.permissions.update');
    Route::delete('admin/roles/{role}', [RoleAdminController::class, 'destroy'])
        ->middleware('permission:roles.delete')
        ->name('admin.roles.destroy');

    Route::put('admin/categories/reorder', [CategoryAdminController::class, 'reorder'])
        ->middleware('permission:categories.update')
        ->name('admin.categories.reorder');
    Route::resource('admin/categories', CategoryAdminController::class)
        ->parameters(['categories' => 'category'])
        ->names('admin.categories')
        ->except(['show'])
        ->middlewareFor('index', 'permission:categories.read')
        ->middlewareFor(['create', 'store'], 'permission:categories.create')
        ->middlewareFor(['edit', 'update'], 'permission:categories.update')
        ->middlewareFor('destroy', 'permission:categories.delete');

    Route::put('admin/machines/reorder', [MachineAdminController::class, 'reorder'])
        ->middleware('permission:machines.update')
        ->name('admin.machines.reorder');
    Route::resource('admin/machines', MachineAdminController::class)
        ->parameters(['machines' => 'machine'])
        ->names('admin.machines')
        ->except(['show'])
        ->middlewareFor('index', 'permission:machines.read')
        ->middlewareFor(['create', 'store'], 'permission:machines.create')
        ->middlewareFor(['edit', 'update'], 'permission:machines.update')
        ->middlewareFor('destroy', 'permission:machines.delete');

    Route::put('admin/machine-types/reorder', [MachineTypeAdminController::class, 'reorder'])
        ->middleware('permission:machine_types.update')
        ->name('admin.machine-types.reorder');
    Route::resource('admin/machine-types', MachineTypeAdminController::class)
        ->parameters(['machine-types' => 'machineType'])
        ->names('admin.machine-types')
        ->except(['show'])
        ->middlewareFor('index', 'permission:machine_types.read')
        ->middlewareFor(['create', 'store'], 'permission:machine_types.create')
        ->middlewareFor(['edit', 'update'], 'permission:machine_types.update')
        ->middlewareFor('destroy', 'permission:machine_types.delete');

    Route::put('admin/types/reorder', [TypeAdminController::class, 'reorder'])
        ->middleware('permission:design_types.update')
        ->name('admin.types.reorder');
    Route::resource('admin/types', TypeAdminController::class)
        ->parameters(['types' => 'type'])
        ->names('admin.types')
        ->except(['show'])
        ->middlewareFor('index', 'permission:design_types.read')
        ->middlewareFor(['create', 'store'], 'permission:design_types.create')
        ->middlewareFor(['edit', 'update'], 'permission:design_types.update')
        ->middlewareFor('destroy', 'permission:design_types.delete');

    Route::put('admin/design-file-types/reorder', [DesignFileTypeAdminController::class, 'reorder'])
        ->middleware('permission:design_file_types.update')
        ->name('admin.design-file-types.reorder');
    Route::resource('admin/design-file-types', DesignFileTypeAdminController::class)
        ->parameters(['design-file-types' => 'designFileType'])
        ->names('admin.design-file-types')
        ->except(['show'])
        ->middlewareFor('index', 'permission:design_file_types.read')
        ->middlewareFor(['create', 'store'], 'permission:design_file_types.create')
        ->middlewareFor(['edit', 'update'], 'permission:design_file_types.update')
        ->middlewareFor('destroy', 'permission:design_file_types.delete');

    Route::get('admin/design-file-inspector', [DesignFileInspectorController::class, 'index'])
        ->middleware('permission:design_file_types.read')
        ->name('admin.design-file-inspector.index');
    Route::post('admin/design-file-inspector', [DesignFileInspectorController::class, 'inspect'])
        ->middleware('permission:design_file_types.read')
        ->name('admin.design-file-inspector.inspect');

    Route::get('admin/machine-screen-extractor', [MachineScreenExtractorController::class, 'index'])
        ->middleware('permission:design_file_types.read')
        ->name('admin.machine-screen-extractor.index');
    Route::post('admin/machine-screen-extractor', [MachineScreenExtractorController::class, 'extract'])
        ->middleware('permission:design_file_types.read')
        ->name('admin.machine-screen-extractor.extract');
    Route::get('admin/gstin-verifier', [GstinVerifierController::class, 'index'])
        ->middleware('permission:branding.read')
        ->name('admin.gstin-verifier.index');
    Route::post('admin/gstin-verifier', [GstinVerifierController::class, 'verify'])
        ->middleware('permission:branding.read')
        ->name('admin.gstin-verifier.verify');
    Route::post('admin/designs/stage/{kind}/{design?}', [DesignAdminController::class, 'stageFile'])
        ->whereIn('kind', ['previewImages', 'stitchFiles'])
        ->name('admin.designs.stage');
    Route::post('admin/designs/validate/{design?}', [DesignAdminController::class, 'validateBeforeUpload'])
        ->name('admin.designs.validate');
    Route::post('admin/designs/extract-machine-screen', [MachineScreenExtractorController::class, 'extractJson'])
        ->middleware('permission:designs.create')
        ->name('admin.designs.extract-machine-screen');

    Route::post('admin/designs/search-by-image', [DesignAdminController::class, 'searchByImage'])
        ->middleware('permission:designs.read')
        ->name('admin.designs.search-by-image');
    Route::get('admin/designs/search-by-image', [DesignAdminController::class, 'imageSearchFallback'])
        ->middleware('permission:designs.read')
        ->name('admin.designs.search-by-image.fallback');
    Route::post('admin/designs/{design}/publish', [DesignAdminController::class, 'publish'])
        ->middleware('permission:designs.update')
        ->name('admin.designs.publish');

    Route::resource('admin/designs', DesignAdminController::class)
        ->parameters(['designs' => 'design'])
        ->names('admin.designs')
        ->except(['show'])
        ->middlewareFor('index', 'permission:designs.read')
        ->middlewareFor(['create', 'store'], 'permission:designs.create')
        ->middlewareFor(['edit', 'update'], 'permission:designs.update')
        ->middlewareFor('destroy', 'permission:designs.delete');

    Route::get('admin/folders/{folder}/files/{file}/preview', [FolderAdminController::class, 'preview'])
        ->middleware('permission:folders.read')
        ->name('admin.folders.files.preview');

    Route::resource('admin/folders', FolderAdminController::class)
        ->parameters(['folders' => 'folder'])
        ->names('admin.folders')
        ->middlewareFor(['index', 'show'], 'permission:folders.read')
        ->middlewareFor(['create', 'store'], 'permission:folders.create')
        ->middlewareFor(['edit', 'update'], 'permission:folders.update')
        ->middlewareFor('destroy', 'permission:folders.delete');

    Route::get('admin/catalogs/{catalog}/files/{file}/preview', [CatalogAdminController::class, 'preview'])
        ->middleware('permission:catalogs.read')
        ->name('admin.catalogs.files.preview');

    Route::resource('admin/catalogs', CatalogAdminController::class)
        ->parameters(['catalogs' => 'catalog'])
        ->names('admin.catalogs')
        ->middlewareFor(['index', 'show'], 'permission:catalogs.read')
        ->middlewareFor(['create', 'store'], 'permission:catalogs.create')
        ->middlewareFor(['edit', 'update'], 'permission:catalogs.update')
        ->middlewareFor('destroy', 'permission:catalogs.delete');

    Route::post('admin/users/{user}/force-logout', [UserAdminController::class, 'forceLogout'])
        ->middleware('permission:users.update')
        ->name('admin.users.force-logout');

    Route::resource('admin/users', UserAdminController::class)
        ->parameters(['users' => 'user'])
        ->names('admin.users')
        ->except(['show'])
        ->middlewareFor('index', 'permission:users.read')
        ->middlewareFor(['create', 'store'], 'permission:users.create')
        ->middlewareFor(['edit', 'update'], 'permission:users.update')
        ->middlewareFor('destroy', 'permission:users.delete');

    Route::resource('admin/purchases', PurchaseAdminController::class)
        ->parameters(['purchases' => 'purchase'])
        ->names('admin.purchases')
        ->only(['index', 'edit', 'update', 'destroy'])
        ->middlewareFor('index', 'permission:purchases.read')
        ->middlewareFor(['edit', 'update'], 'permission:purchases.update')
        ->middlewareFor('destroy', 'permission:purchases.delete');
    Route::post('admin/purchases/{purchase}/invoice', [PurchaseAdminController::class, 'generateInvoice'])
        ->middleware('permission:purchases.update')
        ->name('admin.purchases.invoice.generate');
    Route::get('admin/invoices/{document}/download', [PurchaseAdminController::class, 'downloadInvoice'])
        ->middleware('permission:purchases.read')
        ->name('admin.invoices.download');

    Route::get('admin/withdrawals', [WithdrawalAdminController::class, 'index'])
        ->middleware('permission:withdrawals.view_any')
        ->name('admin.withdrawals.index');
    Route::get('admin/withdrawals/{withdrawal}', [WithdrawalAdminController::class, 'show'])
        ->middleware('permission:withdrawals.view_any')
        ->name('admin.withdrawals.show');
    Route::post('admin/withdrawals/{withdrawal}/approve', [WithdrawalAdminController::class, 'approve'])
        ->middleware('permission:withdrawals.manage')
        ->name('admin.withdrawals.approve');
    Route::post('admin/withdrawals/{withdrawal}/reject', [WithdrawalAdminController::class, 'reject'])
        ->middleware('permission:withdrawals.manage')
        ->name('admin.withdrawals.reject');
    Route::post('admin/withdrawals/{withdrawal}/complete-simulated', [WithdrawalAdminController::class, 'completeSimulated'])
        ->middleware('permission:withdrawals.manage')
        ->name('admin.withdrawals.complete-simulated');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
