<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Permission;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Services\VNPayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\CreatesCustomerCommerceRecords;
use Tests\TestCase;

class OrderCancellationAndPermissionTest extends TestCase
{
    use CreatesCustomerCommerceRecords, RefreshDatabase;

    private function createStaffUser(array $permissionCodes = []): User
    {
        $role = Role::firstOrCreate(['name' => 'STAFF'], ['description' => 'Nhân viên']);
        $permissionIds = [];

        foreach ($permissionCodes as $code) {
            $perm = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'group' => 'Test', 'sort_order' => 1]
            );
            $permissionIds[] = $perm->id;
        }

        $role->permissions()->sync($permissionIds);

        return User::factory()->create([
            'role_id' => $role->id,
            'status' => 1,
        ]);
    }

    private function createAdminUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'ADMIN'], ['description' => 'Quản trị viên']);

        return User::factory()->create([
            'role_id' => $role->id,
            'status' => 1,
        ]);
    }

    private function createSampleOrder(User $customer, string $status = 'PENDING', int $quantity = 2): array
    {
        $records = $this->createProductRecord('sp-test-'.uniqid());
        $variantId = $this->createVariantRecord($records['product_id'], 'SKU-'.uniqid(), 50000);
        $this->createInventoryRecord($variantId, 10, 0);

        $variant = ProductVariant::find($variantId);
        $inventory = Inventory::where('variant_id', $variantId)->first();

        $order = Order::create([
            'user_id' => $customer->id,
            'order_code' => 'TEST-ORD-'.uniqid(),
            'subtotal' => 50000 * $quantity,
            'discount_amount' => 0,
            'shipping_fee' => 0,
            'total_amount' => 50000 * $quantity,
            'payment_method' => 'COD',
            'payment_status' => 'PENDING',
            'order_status' => $status,
            'receiver_name' => $customer->full_name,
            'receiver_phone' => '0912345678',
            'shipping_address' => '123 Đường Test, TP.HCM',
        ]);

        $order->items()->create([
            'variant_id' => $variant->id,
            'product_name' => 'Sản phẩm thử nghiệm',
            'variant_name' => $variant->variant_name,
            'sku' => $variant->sku,
            'price' => 50000,
            'quantity' => $quantity,
            'subtotal' => 50000 * $quantity,
        ]);

        $order->payments()->create([
            'payment_method' => 'COD',
            'amount' => 50000 * $quantity,
            'status' => 'PENDING',
        ]);

        return [$order, $variant, $inventory];
    }

    public function test_customer_can_cancel_pending_order_and_inventory_is_refunded(): void
    {
        $customer = $this->createCustomer('user1@test.com');
        [$order, $variant, $inventory] = $this->createSampleOrder($customer, 'PENDING', 3);

        $initialQty = $inventory->quantity; // 10

        $response = $this->actingAs($customer)
            ->patch(route('orders.cancel', $order));

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertEquals('CANCELLED', $order->fresh()->order_status);
        $this->assertEquals($initialQty + 3, $inventory->fresh()->quantity);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'previous_status' => 'PENDING',
            'new_status' => 'CANCELLED',
            'changed_by_user_id' => $customer->id,
            'note' => 'Khách hàng tự hủy đơn hàng',
        ]);
        $notification = $customer->notifications()->latest()->firstOrFail();
        $this->assertSame('CANCELLED', $notification->data['status']);
        $this->assertSame('Đơn hàng #'.$order->order_code.' đã bị hủy.', $notification->data['message']);

        $this->assertDatabaseHas('inventory_transactions', [
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'transaction_type' => 'IMPORT',
            'quantity' => 3,
        ]);
    }

    public function test_customer_cannot_cancel_shipped_order(): void
    {
        $customer = $this->createCustomer('user2@test.com');
        [$order] = $this->createSampleOrder($customer, 'SHIPPED', 2);

        $response = $this->actingAs($customer)
            ->patch(route('orders.cancel', $order));

        $response->assertSessionHasErrors(['order']);
        $this->assertEquals('SHIPPED', $order->fresh()->order_status);
    }

    public function test_vnpay_failure_cancels_order_and_refunds_inventory(): void
    {
        $customer = $this->createCustomer('user_vnpay@test.com');
        [$order, $variant, $inventory] = $this->createSampleOrder($customer, 'PENDING', 2);
        $order->update(['payment_method' => 'VNPAY']);

        $initialQty = $inventory->quantity;

        // Mock VNPayService to return false for valid signature or non-00 code
        $vnPayService = Mockery::mock(VNPayService::class);
        $vnPayService->shouldReceive('validateSignature')->andReturn(true);
        $this->app->instance(VNPayService::class, $vnPayService);

        $response = $this->actingAs($customer)
            ->get(route('checkout.vnpay.return', [
                'vnp_TxnRef' => $order->id.'_123456',
                'vnp_ResponseCode' => '24', // Customer cancelled
            ]));

        $response->assertRedirect(route('orders.show', $order));
        $response->assertSessionHasErrors(['payment']);

        $this->assertEquals('CANCELLED', $order->fresh()->order_status);
        $this->assertEquals('FAILED', $order->fresh()->payment_status);
        $this->assertEquals($initialQty + 2, $inventory->fresh()->quantity);
    }

    public function test_vnpay_success_records_the_automatic_order_status_change(): void
    {
        $customer = $this->createCustomer('user_vnpay_success@test.com');
        [$order] = $this->createSampleOrder($customer, 'PENDING', 1);
        $order->update(['payment_method' => 'VNPAY']);

        $vnPayService = Mockery::mock(VNPayService::class);
        $vnPayService->shouldReceive('validateSignature')->andReturn(true);
        $this->app->instance(VNPayService::class, $vnPayService);

        $this->actingAs($customer)
            ->get(route('checkout.vnpay.return', [
                'vnp_TxnRef' => $order->id.'_123456',
                'vnp_ResponseCode' => '00',
            ]))
            ->assertRedirect(route('orders.show', $order));

        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'previous_status' => 'PENDING',
            'new_status' => 'PROCESSING',
            'changed_by_user_id' => null,
            'note' => 'Thanh toán VNPay thành công.',
        ]);
    }

    public function test_admin_can_update_order_to_cancelled_and_inventory_is_refunded(): void
    {
        $admin = $this->createAdminUser();
        $customer = $this->createCustomer('user3@test.com');
        [$order, $variant, $inventory] = $this->createSampleOrder($customer, 'PENDING', 2);

        $initialQty = $inventory->quantity;

        $response = $this->actingAs($admin)
            ->patch(route('admin.orders.status.update', $order), [
                'order_status' => 'CANCELLED',
            ]);

        $response->assertRedirect(route('admin.orders.show', $order));
        $this->assertEquals('CANCELLED', $order->fresh()->order_status);
        $this->assertEquals($initialQty + 2, $inventory->fresh()->quantity);
        $this->assertDatabaseHas('admin_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'order.status_updated',
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'subject_label' => '#'.$order->order_code,
        ]);
    }

    public function test_admin_can_update_shipped_order_to_delivered_and_marks_cod_paid(): void
    {
        $admin = $this->createAdminUser();
        $customer = $this->createCustomer('user_shipped@test.com');
        [$order] = $this->createSampleOrder($customer, 'SHIPPED', 2);

        $response = $this->actingAs($admin)
            ->patch(route('admin.orders.status.update', $order), [
                'order_status' => 'DELIVERED',
            ]);

        $response->assertRedirect(route('admin.orders.show', $order));
        $freshOrder = $order->fresh();
        $this->assertEquals('DELIVERED', $freshOrder->order_status);
        $this->assertEquals('PAID', $freshOrder->payment_status);
        $this->assertEquals('SUCCESS', $freshOrder->payments()->first()->status);
        $this->assertNotNull($freshOrder->payments()->first()->paid_at);
    }

    public function test_admin_can_update_shipping_details_and_recalculate_an_unpaid_order(): void
    {
        $admin = $this->createAdminUser();
        $customer = $this->createCustomer('shipping-details@test.com');
        [$order] = $this->createSampleOrder($customer, 'PENDING', 2);

        $this->actingAs($admin)
            ->patch(route('admin.orders.shipping.update', $order), [
                'shipping_carrier' => 'GHN',
                'tracking_number' => 'GHN-123456',
                'estimated_delivery_date' => '2026-12-15',
                'shipping_fee' => '12000',
            ])
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'shipping_carrier' => 'GHN',
            'tracking_number' => 'GHN-123456',
            'shipping_fee' => '12000.00',
            'total_amount' => '112000.00',
        ]);
        $this->assertSame(
            '2026-12-15',
            $order->fresh()->estimated_delivery_date->format('Y-m-d'),
        );
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => 'PENDING',
            'amount' => '112000.00',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'user_id' => $admin->id,
            'action' => 'order.shipping_updated',
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'subject_label' => '#'.$order->order_code,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Thông tin vận chuyển')
            ->assertSee('GHN-123456');

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('GHN')
            ->assertSee('GHN-123456')
            ->assertSee('15/12/2026')
            ->assertSee('12.000 ₫');
    }

    public function test_admin_cannot_change_shipping_fee_after_payment(): void
    {
        $admin = $this->createAdminUser();
        $customer = $this->createCustomer('paid-shipping-details@test.com');
        [$order] = $this->createSampleOrder($customer, 'PROCESSING', 1);
        $order->update(['payment_status' => 'PAID']);

        $this->actingAs($admin)
            ->patch(route('admin.orders.shipping.update', $order), [
                'shipping_carrier' => 'GHTK',
                'tracking_number' => 'GHTK-654321',
                'estimated_delivery_date' => '2026-12-16',
                'shipping_fee' => '5000',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('shipping_fee');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'shipping_carrier' => null,
            'tracking_number' => null,
            'shipping_fee' => '0.00',
            'total_amount' => '50000.00',
        ]);

        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Đơn hàng đã thanh toán; không thể thay đổi phí giao hàng.')
            ->assertSee('readonly', false);
    }

    public function test_admin_can_cancel_shipped_order_and_inventory_is_refunded(): void
    {
        $admin = $this->createAdminUser();
        $customer = $this->createCustomer('user_shipped_cancel@test.com');
        [$order, $variant, $inventory] = $this->createSampleOrder($customer, 'SHIPPED', 2);

        $initialQty = $inventory->quantity;

        $response = $this->actingAs($admin)
            ->patch(route('admin.orders.status.update', $order), [
                'order_status' => 'CANCELLED',
            ]);

        $response->assertRedirect(route('admin.orders.show', $order));
        $this->assertEquals('CANCELLED', $order->fresh()->order_status);
        $this->assertEquals($initialQty + 2, $inventory->fresh()->quantity);
    }

    public function test_staff_without_manage_staff_cannot_access_staff_management(): void
    {
        $staff = $this->createStaffUser(['view_dashboard']);

        $response = $this->actingAs($staff)
            ->get(route('admin.staff.index'));

        $response->assertForbidden();
    }

    public function test_staff_can_view_activity_logs_only_with_product_or_order_permissions(): void
    {
        $productStaff = $this->createStaffUser(['manage_products']);
        $this->actingAs($productStaff)
            ->get(route('admin.activity-logs.index'))
            ->assertOk();

        $orderStaff = $this->createStaffUser(['manage_orders']);
        $this->actingAs($orderStaff)
            ->get(route('admin.activity-logs.index'))
            ->assertOk();

        $staffWithoutRelevantPermission = $this->createStaffUser(['view_dashboard']);
        $this->actingAs($staffWithoutRelevantPermission)
            ->get(route('admin.activity-logs.index'))
            ->assertForbidden();
    }

    public function test_staff_with_manage_staff_can_access_staff_management(): void
    {
        $staff = $this->createStaffUser(['manage_staff']);

        $response = $this->actingAs($staff)
            ->get(route('admin.staff.index'));

        $response->assertOk();
    }

    public function test_staff_without_manage_permissions_cannot_access_permissions(): void
    {
        $staff = $this->createStaffUser(['view_dashboard']);

        $response = $this->actingAs($staff)
            ->get(route('admin.permissions.index'));

        $response->assertForbidden();
    }

    public function test_permissions_matrix_only_manages_staff_and_hides_customer_role(): void
    {
        $admin = $this->createAdminUser();
        $staffRole = Role::firstOrCreate(['name' => 'STAFF'], ['description' => 'Nhân viên']);
        $customerRole = Role::firstOrCreate(['name' => 'CUSTOMER'], ['description' => 'Khách hàng']);
        $inventoryPerm = Permission::firstOrCreate(
            ['code' => 'manage_inventory'],
            ['name' => 'Quản lý tồn kho', 'group' => 'Test', 'sort_order' => 1]
        );
        $customerRole->permissions()->sync([$inventoryPerm->id]);

        $this->actingAs($admin)
            ->get(route('admin.permissions.index'))
            ->assertOk()
            ->assertDontSee('matrix['.$customerRole->id.']', false)
            ->assertSee('Nhân viên');

        $this->actingAs($admin)
            ->post(route('admin.permissions.update'), [
                'matrix' => [
                    $staffRole->id => [$inventoryPerm->id => '1'],
                    $customerRole->id => [$inventoryPerm->id => '1'],
                ],
            ])
            ->assertRedirect();

        $this->assertTrue($staffRole->fresh()->permissions->contains('id', $inventoryPerm->id));
        $this->assertCount(0, $customerRole->fresh()->permissions);
    }

    public function test_restricted_staff_hides_unauthorized_navigation_and_blocks_direct_access(): void
    {
        $staff = $this->createStaffUser(['view_dashboard']);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.inventory.index'))
            ->assertDontSee(route('admin.orders.index'))
            ->assertDontSee(route('admin.permissions.index'));

        $this->actingAs($staff)
            ->get(route('admin.inventory.index'))
            ->assertForbidden();
    }

    public function test_admin_can_delete_product_without_orders_or_inventory_history_but_cannot_delete_ordered_product(): void
    {
        $admin = $this->createAdminUser();
        $records = $this->createProductRecord('sp-xoa-duoc-'.uniqid());
        $variantId = $this->createVariantRecord($records['product_id'], 'SKU-DEL-'.uniqid(), 25000);
        $this->createInventoryRecord($variantId, 0, 0);

        $this->actingAs($admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('delete-product-'.$records['product_id']);

        $this->actingAs($admin)
            ->delete(route('admin.products.destroy', $records['product_id']))
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseMissing('products', ['id' => $records['product_id']]);
        $this->assertDatabaseMissing('product_variants', ['id' => $variantId]);
        $this->assertDatabaseMissing('inventory', ['variant_id' => $variantId]);

        $customer = $this->createCustomer('ordered-product@test.com');
        [, $orderedVariant] = $this->createSampleOrder($customer, 'PENDING', 1);

        $this->actingAs($admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertDontSee('delete-product-'.$orderedVariant->product_id);

        $this->actingAs($admin)
            ->delete(route('admin.products.destroy', $orderedVariant->product_id))
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $orderedVariant->product_id]);
    }

    public function test_admin_can_quick_approve_and_ship_order_from_orders_index(): void
    {
        $admin = $this->createAdminUser();
        $customer = $this->createCustomer('quick-approve@test.com');
        [$order] = $this->createSampleOrder($customer, 'PENDING', 1);

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Xác nhận & giao hàng', false);

        $this->actingAs($admin)
            ->from(route('admin.orders.index'))
            ->patch(route('admin.orders.status.update', $order), [
                'order_status' => 'SHIPPED',
                'return_to' => 'index',
            ])
            ->assertRedirect(route('admin.orders.index'));

        $this->assertEquals('SHIPPED', $order->fresh()->order_status);
    }

    public function test_contact_form_saves_to_database_and_returns_success(): void
    {
        $data = [
            'name' => 'Nguyễn Văn Test',
            'phone' => '0987654321',
            'email' => 'test@example.com',
            'subject' => 'Hỏi báo giá sỉ',
            'message' => 'Tôi muốn mua 100 cây bút bi Thiên Long.',
        ];

        $response = $this->post(route('contact.send'), $data);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('contacts', [
            'email' => 'test@example.com',
            'subject' => 'Hỏi báo giá sỉ',
            'name' => 'Nguyễn Văn Test',
        ]);
    }

    public function test_application_timezone_is_vietnam_bangkok_jakarta(): void
    {
        $this->assertEquals('Asia/Ho_Chi_Minh', config('app.timezone'));
    }
}
