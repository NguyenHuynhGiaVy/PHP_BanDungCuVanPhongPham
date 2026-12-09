@extends('layouts.admin')

@section('title', 'Chi tiết đơn hàng | Stationery Store')
@section('page-heading', 'Đơn hàng')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">ĐƠN HÀNG & KHÁCH HÀNG</span><h1>Chi tiết đơn hàng {{ $order->order_code }}</h1><p>Tạo lúc {{ $order->created_at->format('d/m/Y H:i') }}</p></div>
        <a class="btn btn-outline-secondary admin-icon-button" href="{{ route('admin.orders.index') }}" title="Quay lại danh sách" aria-label="Quay lại danh sách"><i class="bi bi-arrow-left"></i></a>
    </div>
    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <section class="admin-panel mb-4">
                <div class="admin-panel-heading"><div><h2>Sản phẩm đặt mua</h2><p>{{ $order->items->count() }} dòng sản phẩm</p></div></div>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead><tr><th>Sản phẩm</th><th>SKU</th><th>Đơn giá</th><th>Số lượng</th><th>Tạm tính</th></tr></thead>
                        <tbody>
                            @foreach ($order->items as $item)
                                <tr><td><strong>{{ $item->product_name }}</strong><small class="d-block text-secondary">{{ $item->variant_name }}</small></td><td>{{ $item->sku }}</td><td>{{ number_format((float) $item->price) }} ₫</td><td>{{ $item->quantity }}</td><td>{{ number_format((float) $item->subtotal) }} ₫</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="admin-order-total">
                    <span>Tạm tính <strong>{{ number_format((float) $order->subtotal) }} ₫</strong></span>
                    <span>Giảm giá <strong>-{{ number_format((float) $order->discount_amount) }} ₫</strong></span>
                    <span>Phí giao hàng <strong>{{ number_format((float) $order->shipping_fee) }} ₫</strong></span>
                    <span class="admin-order-grand-total">Tổng cộng <strong>{{ number_format((float) $order->total_amount) }} ₫</strong></span>
                </div>
            </section>
            <section class="admin-panel">
                <div class="admin-panel-heading"><div><h2>Thông tin thanh toán</h2><p>Phương thức {{ $order->payment_method }} · {{ $order->payment_status }}</p></div></div>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead><tr><th>Mã giao dịch</th><th>Phương thức</th><th>Số tiền</th><th>Trạng thái</th><th>Thời gian</th></tr></thead>
                        <tbody>
                            @forelse ($order->payments as $payment)
                                <tr><td>{{ $payment->transaction_code ?: '—' }}</td><td>{{ $payment->payment_method }}</td><td>{{ number_format((float) $payment->amount) }} ₫</td><td>{{ $payment->status }}</td><td>{{ $payment->paid_at?->format('d/m/Y H:i') ?: '—' }}</td></tr>
                            @empty
                                <tr><td colspan="5">Chưa có giao dịch thanh toán.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-12 col-xl-4">
            <section class="admin-panel mb-4">
                <div class="admin-panel-heading"><div><h2>Thông tin vận chuyển</h2><p>Đơn vị giao hàng, mã vận đơn và ngày dự kiến nhận</p></div></div>
                <form action="{{ route('admin.orders.shipping.update', $order) }}" method="POST">
                    @csrf @method('PATCH')
                    <div class="mb-3">
                        <label class="form-label" for="shipping-carrier">Đơn vị vận chuyển</label>
                        <input class="form-control" id="shipping-carrier" name="shipping_carrier" type="text" maxlength="100" value="{{ old('shipping_carrier', $order->shipping_carrier) }}" placeholder="Ví dụ: GHN, GHTK">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="tracking-number">Mã vận đơn</label>
                        <input class="form-control" id="tracking-number" name="tracking_number" type="text" maxlength="100" value="{{ old('tracking_number', $order->tracking_number) }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="estimated-delivery-date">Ngày dự kiến nhận</label>
                        <input class="form-control" id="estimated-delivery-date" name="estimated_delivery_date" type="date" value="{{ old('estimated_delivery_date', $order->estimated_delivery_date?->format('Y-m-d')) }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="shipping-fee">Phí giao hàng (₫)</label>
                        <input class="form-control" id="shipping-fee" name="shipping_fee" type="number" min="0" max="9999999999.99" step="0.01" value="{{ old('shipping_fee', $order->shipping_fee) }}" @readonly($order->payment_status === 'PAID') required>
                        @if ($order->payment_status === 'PAID')
                            <small class="form-text text-secondary">Đơn hàng đã thanh toán; không thể thay đổi phí giao hàng.</small>
                        @else
                            <small class="form-text text-secondary">Phí được cộng vào tổng đơn và khoản thanh toán đang chờ.</small>
                        @endif
                    </div>
                    <button class="btn btn-primary w-100" type="submit">Lưu thông tin vận chuyển</button>
                </form>
            </section>
            <section class="admin-panel mb-4">
                <div class="admin-panel-heading"><div><h2>Người nhận</h2></div></div>
                <dl class="admin-details-list">
                    <dt>Khách hàng</dt><dd>{{ $order->user->full_name }}<small class="d-block text-secondary">{{ $order->user->email }}</small></dd>
                    <dt>Người nhận</dt><dd>{{ $order->receiver_name }}</dd>
                    <dt>Điện thoại</dt><dd>{{ $order->receiver_phone }}</dd>
                    <dt>Địa chỉ</dt><dd>{{ $order->shipping_address }}</dd>
                    <dt>Ghi chú</dt><dd>{{ $order->note ?: '—' }}</dd>
                    <dt>Trạng thái</dt><dd>{{ $order->order_status }}</dd>
                </dl>
                @if ($nextStatuses !== [])
                    <form action="{{ route('admin.orders.status.update', $order) }}" method="POST" class="admin-status-form">
                        @csrf @method('PATCH')
                        <label class="form-label" for="order-status">Chuyển trạng thái</label>
                        <select class="form-select mb-2" id="order-status" name="order_status" required>
                            @foreach ($nextStatuses as $status)
                                <option value="{{ $status }}">
                                    {{ match($status) {
                                        'PROCESSING' => 'PROCESSING (Đang xử lý)',
                                        'SHIPPED' => 'SHIPPED (Đang giao hàng)',
                                        'DELIVERED' => 'DELIVERED (Đã giao hàng)',
                                        'CANCELLED' => 'CANCELLED (Hủy đơn & hoàn kho)',
                                        default => $status
                                    } }}
                                </option>
                            @endforeach
                        </select>
                        <label class="form-label" for="status-note">Ghi chú thay đổi</label>
                        <textarea class="form-control mb-2" id="status-note" name="status_note" rows="3" maxlength="1000" placeholder="Ghi chú thêm (không bắt buộc)">{{ old('status_note') }}</textarea>
                        <button class="btn btn-primary w-100" type="submit">Cập nhật trạng thái</button>
                    </form>
                @else
                    <p class="small text-secondary mb-0">Đơn hàng không có bước xử lý tiếp theo trong luồng hiện tại.</p>
                @endif
            </section>
            <section class="admin-panel">
                <div class="admin-panel-heading"><div><h2>Lịch sử trạng thái</h2><p>{{ $order->statusHistories->count() }} lần ghi nhận</p></div></div>
                <div class="list-group list-group-flush">
                    @forelse ($order->statusHistories as $history)
                        <div class="list-group-item px-0">
                            <strong>{{ $history->previous_status ?? 'Khởi tạo' }} → {{ $history->new_status }}</strong>
                            <small class="d-block text-secondary">{{ $history->changed_at->format('d/m/Y H:i:s') }} · {{ $history->changedBy?->full_name ?? 'Hệ thống' }}</small>
                            @if ($history->note)
                                <span class="d-block mt-1">{{ $history->note }}</span>
                            @endif
                        </div>
                    @empty
                        <p class="mb-0 text-secondary">Chưa có lịch sử trạng thái.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
