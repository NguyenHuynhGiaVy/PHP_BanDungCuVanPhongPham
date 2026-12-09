<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderStatusChangedNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'order_code' => $this->order->order_code,
            'status' => $this->order->order_status,
            'message' => match ($this->order->order_status) {
                'PROCESSING' => 'Đơn hàng #'.$this->order->order_code.' đã được xác nhận.',
                'SHIPPED' => 'Đơn hàng #'.$this->order->order_code.' đang được giao.',
                'DELIVERED' => 'Đơn hàng #'.$this->order->order_code.' đã giao thành công.',
                'CANCELLED' => 'Đơn hàng #'.$this->order->order_code.' đã bị hủy.',
                default => 'Trạng thái đơn hàng #'.$this->order->order_code.' đã được cập nhật.',
            },
            'url' => route('orders.show', $this->order),
        ];
    }
}
