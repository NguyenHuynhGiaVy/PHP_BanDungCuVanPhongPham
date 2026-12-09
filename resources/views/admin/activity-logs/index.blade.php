@extends('layouts.admin')

@section('title', 'Lịch sử thao tác | Stationery Store')
@section('page-heading', 'Lịch sử thao tác')

@section('content')
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">HỆ THỐNG</span>
            <h1>Lịch sử thao tác quản trị</h1>
            <p>Theo dõi nhân viên đã thêm, sửa, xóa sản phẩm hoặc cập nhật đơn hàng.</p>
        </div>
    </div>

    <section class="admin-panel">
        <div class="admin-panel-heading">
            <div>
                <h2>Các thao tác gần đây</h2>
                <p>{{ $activityLogs->total() }} thao tác được ghi nhận</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Nhân viên</th>
                        <th>Thao tác</th>
                        <th>Đối tượng</th>
                        <th>Chi tiết</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($activityLogs as $activityLog)
                        @php
                            $actionLabel = match ($activityLog->action) {
                                'product.created' => 'Thêm sản phẩm',
                                'product.updated' => 'Sửa sản phẩm',
                                'product.deleted' => 'Xóa sản phẩm',
                                'order.status_updated' => 'Cập nhật trạng thái đơn hàng',
                                'order.shipping_updated' => 'Cập nhật vận chuyển',
                                default => $activityLog->action,
                            };
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $activityLog->created_at->format('d/m/Y H:i:s') }}</td>
                            <td>
                                {{ $activityLog->user?->full_name ?? 'Nhân viên đã xóa' }}
                                @if ($activityLog->user)
                                    <small class="d-block text-secondary">{{ $activityLog->user->email }}</small>
                                @endif
                            </td>
                            <td>{{ $actionLabel }}</td>
                            <td>
                                <span class="badge text-bg-light">{{ $activityLog->subject_type === 'product' ? 'Sản phẩm' : 'Đơn hàng' }}</span>
                                <strong class="d-block mt-1">{{ $activityLog->subject_label }}</strong>
                            </td>
                            <td>{{ $activityLog->description }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5"><div class="admin-empty-note">Chưa có thao tác nào được ghi nhận.</div></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $activityLogs->links() }}</div>
    </section>
@endsection
