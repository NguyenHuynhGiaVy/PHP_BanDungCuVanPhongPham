<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $notifications = $user->notifications()->latest()->limit(10)->get();
        $usedCouponIds = $user->coupons()->wherePivotNotNull('used_at')->pluck('coupons.id');
        $availableCoupons = Coupon::query()
            ->availableForRedemption()
            ->where(static fn (Builder $query): Builder => $query
                ->where('audience', 'public')
                ->orWhere(static fn (Builder $privateQuery): Builder => $privateQuery
                    ->where('audience', 'private')
                    ->whereHas('users', static fn (Builder $userQuery): Builder => $userQuery->whereKey($user->id))))
            ->whereNotIn('id', $usedCouponIds)
            ->orderBy('end_date')
            ->get(['id', 'code', 'discount_type', 'discount_value', 'max_discount', 'min_order_value', 'audience', 'end_date']);

        foreach ($notifications as $notification) {
            if ($notification->read_at === null) {
                $notification->markAsRead();
            }
        }

        return view('account.show', [
            'user' => $user,
            'recentOrders' => $user->orders()->latest()->limit(5)->get(),
            'addresses' => $user->addresses()->latest()->get(),
            'notifications' => $notifications,
            'availableCoupons' => $availableCoupons,
            'claimedCouponIds' => $user->coupons()
                ->wherePivotNotNull('claimed_at')
                ->wherePivotNull('used_at')
                ->pluck('coupons.id')
                ->all(),
        ]);
    }

    public function update(UpdateAccountRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return back()->with('status', 'Thông tin tài khoản đã được cập nhật.');
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->validated('password'),
        ]);

        return back()->with('status', 'Mật khẩu đã được cập nhật.');
    }
}
