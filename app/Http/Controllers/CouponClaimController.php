<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CouponClaimController extends Controller
{
    public function store(Request $request, Coupon $coupon): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $isEligible = $coupon->status === 1
            && $coupon->start_date <= now()
            && $coupon->end_date >= now()
            && ($coupon->usage_limit === null || $coupon->used_count < $coupon->usage_limit);

        if ($coupon->audience === 'private') {
            $isEligible = $isEligible && $coupon->users()->whereKey($user->id)->exists();
        }

        if (! $isEligible) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Mã giảm giá không hợp lệ hoặc đã hết hạn.',
                ], 422);
            }

            return back()->withErrors(['coupon' => 'Mã giảm giá không hợp lệ hoặc đã hết hạn.']);
        }

        $existingPivot = $coupon->users()->whereKey($user->id)->first()?->pivot;

        if ($existingPivot !== null) {
            if ($existingPivot->claimed_at === null) {
                $coupon->users()->updateExistingPivot($user->id, [
                    'claimed_at' => now(),
                ]);
            }
        } else {
            $coupon->users()->attach($user->id, [
                'assigned_at' => now(),
                'claimed_at' => now(),
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'code' => $coupon->code,
                'message' => 'Đã nhận mã '.$coupon->code.'. Mã sẽ tự động áp dụng khi đơn hàng đủ điều kiện.',
            ]);
        }

        return back()->with('status', 'Đã nhận mã '.$coupon->code.'.');
    }
}
