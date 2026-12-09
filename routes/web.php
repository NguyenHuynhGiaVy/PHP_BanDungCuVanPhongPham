<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AddressBookController;
use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\BrandController as AdminBrandController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\InventoryController as AdminInventoryController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PermissionController as AdminPermissionController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductImageController as AdminProductImageController;
use App\Http\Controllers\Admin\ProductVariantController as AdminProductVariantController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Admin\SupplierController as AdminSupplierController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CouponClaimController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/gioi-thieu', [PageController::class, 'about'])->name('about');
Route::get('/lien-he', [PageController::class, 'contact'])->name('contact');
Route::post('/lien-he', [PageController::class, 'sendContact'])->name('contact.send');
Route::get('/search/suggestions', [ProductController::class, 'suggestions'])->name('search.suggestions');
Route::get('/search', [ProductController::class, 'index'])->name('search');
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/category/{category:slug}', [ProductController::class, 'category'])
    ->name('products.category');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::post('/chatbot/message', [ChatbotController::class, 'message'])->name('chatbot.message');
Route::post('/chatbot/reset', [ChatbotController::class, 'reset'])->name('chatbot.reset');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticationController::class, 'createLogin'])->name('login');
    Route::post('/login', [AuthenticationController::class, 'storeLogin'])->middleware('throttle:login')->name('login.store');
    Route::get('/register', [AuthenticationController::class, 'createRegistration'])->name('register');
    Route::post('/register', [AuthenticationController::class, 'storeRegistration'])->name('register.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('password.update');
});

Route::post('/logout', [AuthenticationController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');
    Route::post('/account/addresses', [AddressBookController::class, 'store'])->name('account.addresses.store');
    Route::put('/account/addresses/{address}', [AddressBookController::class, 'update'])
        ->whereNumber('address')
        ->name('account.addresses.update');
    Route::patch('/account/addresses/{address}/default', [AddressBookController::class, 'setDefault'])
        ->whereNumber('address')
        ->name('account.addresses.default');
    Route::delete('/account/addresses/{address}', [AddressBookController::class, 'destroy'])
        ->whereNumber('address')
        ->name('account.addresses.destroy');

    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/items', [CartController::class, 'store'])->name('cart.items.store');
    Route::put('/cart/items/{cartItem}', [CartController::class, 'update'])->whereNumber('cartItem')->name('cart.items.update');
    Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->whereNumber('cartItem')->name('cart.items.destroy');

    Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::get('/checkout/vnpay-return', [CheckoutController::class, 'vnpayReturn'])->name('checkout.vnpay.return');
    Route::post('/coupons/{coupon}/claim', [CouponClaimController::class, 'store'])
        ->whereNumber('coupon')
        ->name('coupons.claim');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::patch('/orders/{order}/received', [OrderController::class, 'confirmReceived'])->whereNumber('order')->name('orders.received');
    Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');

    Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
    Route::post('/wishlist/products/{product}', [WishlistController::class, 'store'])->whereNumber('product')->name('wishlist.store');
    Route::delete('/wishlist/{wishlist}', [WishlistController::class, 'destroy'])->whereNumber('wishlist')->name('wishlist.destroy');

    Route::post('/products/{product}/reviews', [ReviewController::class, 'store'])->whereNumber('product')->name('reviews.store');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'admin'])
    ->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('activity-logs', [AdminActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('/dashboard/export-excel', [AdminDashboardController::class, 'exportExcel'])
            ->middleware('permission:view_dashboard')
            ->name('dashboard.export-excel');

        Route::middleware('permission:manage_products')->group(function (): void {
            Route::resource('products', AdminProductController::class)->except('show');
            Route::resource('products.variants', AdminProductVariantController::class)
                ->except(['index', 'show'])
                ->scoped(['product' => 'id', 'variant' => 'id']);
            Route::patch('products/{product}/images/{image}/primary', [AdminProductImageController::class, 'setPrimary'])
                ->scopeBindings()
                ->name('products.images.primary');
            Route::delete('products/{product}/images/{image}', [AdminProductImageController::class, 'destroy'])
                ->scopeBindings()
                ->name('products.images.destroy');
        });

        Route::middleware('permission:manage_categories')->group(function (): void {
            Route::resource('categories', AdminCategoryController::class)->except('show');
            Route::resource('brands', AdminBrandController::class)->except('show');
            Route::resource('suppliers', AdminSupplierController::class)->except('show');
        });

        Route::middleware('permission:manage_inventory')->group(function (): void {
            Route::get('inventory', [AdminInventoryController::class, 'index'])->name('inventory.index');
            Route::post('inventory/{inventory}/adjustments', [AdminInventoryController::class, 'adjust'])->name('inventory.adjust');
        });

        Route::middleware('permission:manage_orders')->group(function (): void {
            Route::get('orders', [AdminOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
            Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status.update');
            Route::patch('orders/{order}/shipping', [AdminOrderController::class, 'updateShipping'])->name('orders.shipping.update');
        });

        Route::middleware('permission:manage_customers')->group(function (): void {
            Route::get('customers', [AdminCustomerController::class, 'index'])->name('customers.index');
            Route::get('customers/{customer}', [AdminCustomerController::class, 'show'])->name('customers.show');
            Route::patch('customers/{customer}', [AdminCustomerController::class, 'update'])->name('customers.update');
        });

        Route::middleware('permission:manage_coupons')->group(function (): void {
            Route::resource('coupons', AdminCouponController::class)->except('show');
            Route::post('coupons/{coupon}/send', [AdminCouponController::class, 'send'])
                ->name('coupons.send');
        });

        Route::middleware('permission:manage_reviews')->group(function (): void {
            Route::get('reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
            Route::put('reviews/{review}', [AdminReviewController::class, 'update'])->name('reviews.update');
        });

        Route::middleware('permission:manage_permissions')->group(function (): void {
            Route::get('permissions', [AdminPermissionController::class, 'index'])->name('permissions.index');
            Route::post('permissions', [AdminPermissionController::class, 'update'])->name('permissions.update');
        });

        Route::middleware('permission:manage_staff')->group(function (): void {
            Route::resource('staff', AdminStaffController::class)->except('show');
        });
    });
