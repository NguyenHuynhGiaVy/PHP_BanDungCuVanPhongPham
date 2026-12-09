<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderEmailNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $statusMessage = match ($this->order->order_status) {
            'PENDING' => 'Chúng tôi đã tiếp nhận đơn hàng và sẽ sớm xác nhận.',
            'PROCESSING' => 'Đơn hàng của bạn đã được xác nhận và đang được chuẩn bị.',
            'SHIPPED' => 'Đơn hàng của bạn đang trên đường giao đến.',
            'DELIVERED' => 'Đơn hàng của bạn đã được giao thành công.',
            'CANCELLED' => 'Đơn hàng của bạn đã bị hủy.',
            default => 'Trạng thái đơn hàng của bạn vừa được cập nhật.',
        };

        $subject = match ($this->order->order_status) {
            'PENDING' => 'Đã tiếp nhận đơn hàng #'.$this->order->order_code,
            'PROCESSING' => 'Đơn hàng #'.$this->order->order_code.' đã được xác nhận',
            'SHIPPED' => 'Đơn hàng #'.$this->order->order_code.' đang được giao',
            'DELIVERED' => 'Đơn hàng #'.$this->order->order_code.' đã giao thành công',
            'CANCELLED' => 'Đơn hàng #'.$this->order->order_code.' đã bị hủy',
            default => 'Cập nhật đơn hàng #'.$this->order->order_code,
        };

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Xin chào '.$notifiable->full_name)
            ->line($statusMessage)
            ->line('Mã đơn hàng: '.$this->order->order_code)
            ->line('Tổng giá trị: '.number_format((float) $this->order->total_amount, 0, ',', '.').' ₫')
            ->action('Xem đơn hàng', route('orders.show', $this->order))
            ->line('Cảm ơn bạn đã mua sắm tại cửa hàng chúng tôi.');
    }
}
