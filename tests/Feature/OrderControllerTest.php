<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCustomerCommerceRecords;
use Tests\TestCase;

class OrderControllerTest extends TestCase
{
    use CreatesCustomerCommerceRecords;
    use RefreshDatabase;

    public function test_customer_cannot_view_another_customers_order(): void
    {
        $owner = $this->createCustomer('order-owner@example.test');
        $otherCustomer = $this->createCustomer('order-visitor@example.test');
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $owner->id,
            'order_code' => 'ORDER-PRIVATE-001',
            'subtotal' => 10000,
            'total_amount' => 10000,
            'payment_method' => 'MOCK',
            'receiver_name' => 'Khách hàng chủ',
            'receiver_phone' => '0900000000',
            'shipping_address' => 'Địa chỉ riêng tư',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($otherCustomer)
            ->get(route('orders.show', $orderId))
            ->assertNotFound();
    }

    public function test_customer_can_view_their_order_details(): void
    {
        $user = $this->createCustomer();
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $user->id,
            'order_code' => 'ORDER-OWNED-001',
            'subtotal' => 10000,
            'total_amount' => 10000,
            'payment_method' => 'MOCK',
            'payment_status' => 'PAID',
            'order_status' => 'PROCESSING',
            'receiver_name' => 'Nguyễn An',
            'receiver_phone' => '0900000000',
            'shipping_address' => 'Số 1, Phường A, Quận B, Hà Nội',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('orders.show', $orderId))
            ->assertOk()
            ->assertSee('ORDER-OWNED-001')
            ->assertSee('Thanh toán mô phỏng thành công');
    }

    public function test_customer_confirmation_is_recorded_in_order_status_history(): void
    {
        $user = $this->createCustomer();
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $user->id,
            'order_code' => 'ORDER-RECEIVED-001',
            'subtotal' => 10000,
            'total_amount' => 10000,
            'payment_method' => 'COD',
            'payment_status' => 'PENDING',
            'order_status' => 'SHIPPED',
            'receiver_name' => $user->full_name,
            'receiver_phone' => '0900000000',
            'shipping_address' => 'Địa chỉ nhận hàng',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->patch(route('orders.received', $orderId))
            ->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'order_status' => 'DELIVERED',
            'payment_status' => 'PAID',
        ]);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $orderId,
            'previous_status' => 'SHIPPED',
            'new_status' => 'DELIVERED',
            'changed_by_user_id' => $user->id,
            'note' => 'Khách hàng xác nhận đã nhận hàng.',
        ]);
        $notification = $user->notifications()->latest()->firstOrFail();
        $this->assertSame('DELIVERED', $notification->data['status']);
        $this->assertSame('Đơn hàng #ORDER-RECEIVED-001 đã giao thành công.', $notification->data['message']);

        $this->get(route('orders.show', $orderId))
            ->assertOk()
            ->assertSee('Lịch sử trạng thái')
            ->assertSee('Đang giao hàng → Đã nhận hàng');
    }
}
