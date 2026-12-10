<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Coupon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');
            $normalizedEmail = is_string($email) ? Str::lower(trim($email)) : '';
            $key = Str::transliterate($normalizedEmail.'|'.$request->ip());

            return Limit::perMinute(5)->by($key);
        });

        View::composer('layouts.partials.navigation', function (ViewInstance $view): void {
            $view->with(
                'navigationCategories',
                Category::query()
                    ->where('status', 1)
                    ->orderBy('name')
                    ->get(['id', 'name', 'slug'])
            );
        });

        View::composer('layouts.partials.header', function (ViewInstance $view): void {
            $user = auth()->user();
            $cartItemCount = $user?->cart()
                ->withSum('items', 'quantity')
                ->value('items_sum_quantity') ?? 0;
            $headerNotifications = collect();
            $headerCoupons = collect();
            $claimedHeaderCouponIds = [];
            $unreadNotificationCount = 0;

            if ($user === null || ! $user->isStaffOrAdmin()) {
                $headerCoupons = Coupon::query()
                    ->availableForRedemption()
                    ->where('audience', 'public')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(4)
                    ->get(['id', 'code', 'discount_type', 'discount_value', 'min_order_value', 'end_date']);

                if ($user !== null) {
                    $headerNotifications = $user->notifications()->latest()->limit(5)->get();
                    $unreadNotificationCount = $user->unreadNotifications()->count();
                    $claimedHeaderCouponIds = $user->coupons()
                        ->wherePivotNotNull('claimed_at')
                        ->wherePivotNull('used_at')
                        ->pluck('coupons.id')
                        ->all();
                }
            }

            $newHeaderCouponCount = $headerCoupons
                ->reject(static fn (Coupon $coupon): bool => in_array($coupon->id, $claimedHeaderCouponIds, true))
                ->count();

            $view->with([
                'cartItemCount' => (int) $cartItemCount,
                'headerNotifications' => $headerNotifications,
                'headerCoupons' => $headerCoupons,
                'claimedHeaderCouponIds' => $claimedHeaderCouponIds,
                'unreadNotificationCount' => $unreadNotificationCount,
                'headerAlertCount' => $unreadNotificationCount + $newHeaderCouponCount,
            ]);
        });
    }
}
