<?php

namespace App\Http\Controllers\Admin;

use App\Actions\CancelOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOrderShippingRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Models\AdminActivityLog;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'order_status' => ['nullable', 'in:PENDING,PROCESSING,SHIPPED,DELIVERED,CANCELLED'],
        ]);

        return view('admin.orders.index', [
            'orders' => Order::query()
                ->with('user:id,full_name,email')
                ->when($filters['q'] ?? null, static fn (Builder $query, string $term): Builder => $query
                    ->where(static fn (Builder $orderQuery): Builder => $orderQuery
                        ->where('order_code', 'like', '%'.$term.'%')
                        ->orWhere('receiver_name', 'like', '%'.$term.'%')
                        ->orWhere('receiver_phone', 'like', '%'.$term.'%')))
                ->when($filters['order_status'] ?? null, static fn (Builder $query, string $status): Builder => $query->where('order_status', $status))
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function show(Order $order): View
    {
        $order->load([
            'user:id,full_name,email,phone',
            'items',
            'payments',
            'statusHistories.changedBy:id,full_name',
        ]);

        return view('admin.orders.show', [
            'order' => $order,
            'nextStatuses' => $this->nextStatuses($order),
        ]);
    }

    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Order $order,
        CancelOrder $cancelOrder,
    ): RedirectResponse {
        $status = $request->validated('order_status');

        if (! in_array($status, $this->nextStatuses($order), true)) {
            throw ValidationException::withMessages([
                'order_status' => 'Không thể chuyển đơn hàng sang trạng thái đã chọn.',
            ]);
        }

        $redirectTarget = $request->input('return_to') === 'index'
            ? back()
            : redirect()->route('admin.orders.show', $order);
        $previousStatus = $order->order_status;
        $note = $status === 'CANCELLED'
            ? ($request->validated('status_note') ?: 'Quản trị viên chuyển trạng thái sang Đã hủy')
            : ($request->validated('status_note') ?: 'Quản trị viên cập nhật trạng thái.');
        $actor = $request->user();
        $actorId = (int) $actor->getAuthIdentifier();

        DB::transaction(function () use ($status, $order, $cancelOrder, $actor, $actorId, $previousStatus, $note): void {
            if ($status === 'CANCELLED') {
                $cancelOrder->handle($order, $note, $actor);
            } elseif ($status === 'DELIVERED') {
                $updateData = [];

                if ($order->payment_method === 'COD') {
                    $updateData['payment_status'] = 'PAID';
                }

                $order->transitionStatusTo(
                    'DELIVERED',
                    $actor,
                    $note,
                    $updateData,
                );

                if ($order->payment_method === 'COD') {
                    $order->payments()->latest('id')->first()?->update([
                        'status' => 'SUCCESS',
                        'paid_at' => now(),
                    ]);
                }
            } else {
                $order->transitionStatusTo($status, $actor, $note);
            }

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'order.status_updated',
                'subject_type' => 'order',
                'subject_id' => $order->id,
                'subject_label' => '#'.$order->order_code,
                'description' => 'Cập nhật trạng thái đơn hàng từ '.$previousStatus.' sang '.$status.'. Ghi chú: '.$note,
                'created_at' => now(),
            ]);
        });

        $message = match ($status) {
            'CANCELLED' => 'Đơn hàng đã được hủy và tồn kho đã được hoàn lại.',
            'DELIVERED' => 'Đơn hàng đã được cập nhật sang trạng thái Đã giao hàng (DELIVERED).',
            default => 'Trạng thái đơn hàng đã được cập nhật.',
        };

        return $redirectTarget->with('status', $message);
    }

    public function updateShipping(UpdateOrderShippingRequest $request, Order $order): RedirectResponse
    {
        $shippingDetails = $request->validated();
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($shippingDetails, $order, $actorId): void {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $submittedShippingFee = number_format((float) $shippingDetails['shipping_fee'], 2, '.', '');
            $currentShippingFee = number_format((float) $lockedOrder->shipping_fee, 2, '.', '');

            if ($lockedOrder->payment_status === 'PAID' && $submittedShippingFee !== $currentShippingFee) {
                throw ValidationException::withMessages([
                    'shipping_fee' => 'Không thể thay đổi phí giao hàng vì đơn hàng đã thanh toán.',
                ]);
            }

            $updateData = [
                'shipping_carrier' => $shippingDetails['shipping_carrier'],
                'tracking_number' => $shippingDetails['tracking_number'],
                'estimated_delivery_date' => $shippingDetails['estimated_delivery_date'],
            ];

            if ($lockedOrder->payment_status !== 'PAID') {
                $totalAmount = number_format(max(
                    0,
                    (float) $lockedOrder->subtotal
                        - (float) $lockedOrder->discount_amount
                        + (float) $submittedShippingFee,
                ), 2, '.', '');

                $updateData['shipping_fee'] = $submittedShippingFee;
                $updateData['total_amount'] = $totalAmount;
            }

            $lockedOrder->update($updateData);

            if ($lockedOrder->payment_status !== 'PAID') {
                $lockedOrder->payments()
                    ->where('status', 'PENDING')
                    ->update(['amount' => $updateData['total_amount']]);
            }

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'order.shipping_updated',
                'subject_type' => 'order',
                'subject_id' => $lockedOrder->id,
                'subject_label' => '#'.$lockedOrder->order_code,
                'description' => 'Cập nhật thông tin vận chuyển đơn hàng #'.$lockedOrder->order_code.'.',
                'created_at' => now(),
            ]);
        });

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Thông tin vận chuyển đã được cập nhật.');
    }

    /**
     * @return list<string>
     */
    private function nextStatuses(Order $order): array
    {
        return match ($order->order_status) {
            'PENDING' => $order->payment_status === 'PAID'
                || $order->payment_method === 'COD'
                ? ['PROCESSING', 'SHIPPED', 'CANCELLED']
                : ['CANCELLED'],
            'PROCESSING' => $order->payment_status === 'PAID'
                || $order->payment_method === 'COD'
                ? ['SHIPPED', 'CANCELLED']
                : ['CANCELLED'],
            'SHIPPED' => ['DELIVERED', 'CANCELLED'],
            default => [],
        };
    }
}
