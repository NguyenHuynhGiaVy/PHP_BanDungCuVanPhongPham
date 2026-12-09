<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OrderEmailNotification;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrderEmailNotificationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_order_status_email_is_sent_after_the_status_transaction_commits(): void
    {
        Notification::fake();

        $role = Role::query()->create([
            'name' => 'CUSTOMER',
            'description' => 'Khách hàng',
        ]);
        $user = User::query()->create([
            'role_id' => $role->id,
            'full_name' => 'Khách hàng thử nghiệm',
            'email' => 'order-status-email@example.test',
            'password' => 'test-password',
            'status' => 1,
        ]);
        $order = Order::query()->create([
            'user_id' => $user->id,
            'order_code' => 'MAIL-STATUS-001',
            'subtotal' => '25000.00',
            'discount_amount' => '0.00',
            'shipping_fee' => '0.00',
            'total_amount' => '25000.00',
            'payment_method' => 'COD',
            'payment_status' => 'PENDING',
            'order_status' => 'PROCESSING',
            'receiver_name' => 'Nguyễn An',
            'receiver_phone' => '0900000000',
            'shipping_address' => 'Số 1, Hà Nội',
        ]);

        $order->transitionStatusTo('SHIPPED');

        Notification::assertSentTo($user, OrderEmailNotification::class, function (
            OrderEmailNotification $notification,
            array $channels,
        ): bool {
            $mail = $notification->toMail($notification->order->user);

            return $channels === ['mail']
                && $mail->subject === 'Đơn hàng #MAIL-STATUS-001 đang được giao';
        });
    }
}
