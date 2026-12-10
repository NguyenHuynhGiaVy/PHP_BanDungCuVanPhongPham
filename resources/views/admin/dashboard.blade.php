@extends('layouts.admin')

@section('title', 'Dashboard quản trị | Stationery Store')
@section('page-heading', 'Dashboard')

@section('content')
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">TỔNG QUAN</span>
            <h1>Dashboard</h1>
            <p>Số liệu được tổng hợp trực tiếp từ dữ liệu cửa hàng.</p>
        </div>
        <a class="btn btn-success" href="{{ route('admin.dashboard.export-excel') }}">
            <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Xuất Excel
        </a>
    </div>

    <div class="row row-cols-2 row-cols-lg-3 row-cols-xl-5 g-3 mb-4">
        @foreach ([
            ['Sản phẩm', $statistics['products'], 'bi-box-seam', 'blue', route('admin.products.index'), false, 'manage_products'],
            ['Danh mục', $statistics['categories'], 'bi-collection', 'orange', route('admin.categories.index'), false, 'manage_categories'],
            ['Thương hiệu', $statistics['brands'], 'bi-award', 'green', route('admin.brands.index'), false, 'manage_categories'],
            ['Đơn hàng', $statistics['orders'], 'bi-receipt', 'purple', route('admin.orders.index'), false, 'manage_orders'],
            ['Doanh thu đã thanh toán', $statistics['revenue'], 'bi-currency-exchange', 'green', route('admin.orders.index'), true, 'manage_orders'],
        ] as [$label, $value, $icon, $color, $url, $isCurrency, $requiredPermission])
            <div class="col">
                @if (auth()->user()->hasPermission($requiredPermission))
                    <a class="admin-stat-card" href="{{ $url }}">
                        <span class="admin-stat-icon admin-stat-{{ $color }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                        <span class="admin-stat-copy">
                            <small>{{ $label }}</small>
                            <strong>{{ $isCurrency ? number_format((float) $value, 0, ',', '.').' ₫' : number_format($value) }}</strong>
                        </span>
                        <i class="bi bi-arrow-up-right admin-stat-arrow" aria-hidden="true"></i>
                    </a>
                @else
                    <div class="admin-stat-card">
                        <span class="admin-stat-icon admin-stat-{{ $color }}"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                        <span class="admin-stat-copy">
                            <small>{{ $label }}</small>
                            <strong>{{ $isCurrency ? number_format((float) $value, 0, ',', '.').' ₫' : number_format($value) }}</strong>
                        </span>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <section class="admin-panel mb-4">
        <div class="admin-panel-heading">
            <div>
                <h2>Chọn kỳ doanh thu</h2>
                <p>Chọn ngày, tháng hoặc năm để xem báo cáo tương ứng.</p>
            </div>
        </div>
        <div class="row g-3">
            <form class="col-12 col-md-4" action="{{ route('admin.dashboard') }}" method="GET">
                <input type="hidden" name="period" value="day">
                <label class="form-label" for="revenue-day">Doanh thu ngày</label>
                <div class="input-group">
                    <input class="form-control" id="revenue-day" name="day" type="date" value="{{ $selectedDay }}" required>
                    <button class="btn btn-outline-primary" type="submit">Xem ngày</button>
                </div>
            </form>
            <form class="col-12 col-md-4" action="{{ route('admin.dashboard') }}" method="GET">
                <input type="hidden" name="period" value="month">
                <label class="form-label" for="revenue-month">Doanh thu tháng</label>
                <div class="input-group">
                    <input class="form-control" id="revenue-month" name="month" type="month" value="{{ $selectedMonth }}" required>
                    <button class="btn btn-outline-primary" type="submit">Xem tháng</button>
                </div>
            </form>
            <form class="col-12 col-md-4" action="{{ route('admin.dashboard') }}" method="GET">
                <input type="hidden" name="period" value="year">
                <label class="form-label" for="revenue-year">Doanh thu năm</label>
                <div class="input-group">
                    <input class="form-control" id="revenue-year" name="year" type="number" min="2000" max="2100" step="1" value="{{ $selectedYear }}" required>
                    <button class="btn btn-outline-primary" type="submit">Xem năm</button>
                </div>
            </form>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
            <span class="fw-semibold">Tổng doanh thu {{ $revenueReportLabel }}</span>
            <strong class="text-primary">{{ number_format($revenueTotal, 0, ',', '.') }} ₫</strong>
        </div>
    </section>

    @php
        $chartLabels = $revenueReport->pluck('label')->values();
        $chartRevenue = $revenueReport->pluck('revenue')->values();
        $chartStatuses = $orderStatusCounts->values();
    @endphp

    <div class="row g-4 mb-4">
        <section class="col-12 col-xl-8">
            <div class="admin-panel h-100">
                <div class="admin-panel-heading">
                    <div>
                        <h2>Doanh thu {{ $revenueReportLabel }}</h2>
                        <p>Đơn đã thanh toán, không tính đơn hủy</p>
                    </div>
                </div>
                <div class="admin-chart-wrap">
                    <canvas
                        id="admin-revenue-chart"
                        height="260"
                        aria-label="Biểu đồ doanh thu"
                        data-labels="{{ json_encode($chartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }}"
                        data-revenue="{{ json_encode($chartRevenue, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }}"></canvas>
                </div>
            </div>
        </section>
        <aside class="col-12 col-xl-4">
            <div class="admin-panel h-100">
                <div class="admin-panel-heading">
                    <div>
                        <h2>Trạng thái đơn hàng</h2>
                        <p>Tỷ lệ theo trạng thái hiện tại</p>
                    </div>
                </div>
                <div class="admin-chart-wrap admin-chart-donut-wrap">
                    <canvas
                        id="admin-orders-chart"
                        height="220"
                        aria-label="Biểu đồ trạng thái đơn hàng"
                        data-values="{{ json_encode($chartStatuses, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }}"></canvas>
                </div>
                <div class="admin-chart-legend">
                    @foreach ($orderStatusCounts as $status => $count)
                        <span><i class="admin-status-dot admin-status-dot-{{ strtolower($status) }}"></i>{{ $status }}: <strong>{{ $count }}</strong></span>
                    @endforeach
                </div>
            </div>
        </aside>
    </div>

    <div class="row g-4">
        <section class="col-12 col-xl-8">
            <div class="admin-panel">
                <div class="admin-panel-heading">
                    <div>
                        <h2>Đơn hàng gần đây</h2>
                        <p>Các đơn hàng mới nhất trong hệ thống</p>
                    </div>
                    @if (auth()->user()->hasPermission('manage_orders'))
                        <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.orders.index') }}">Tất cả đơn hàng</a>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead>
                            <tr><th>Mã đơn</th><th>Khách hàng</th><th>Trạng thái</th><th class="text-end">Tổng tiền</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($recentOrders as $order)
                                <tr>
                                    <td><a class="fw-semibold" href="{{ route('admin.orders.show', $order) }}">{{ $order->order_code }}</a><small class="d-block text-secondary">{{ $order->created_at->format('d/m/Y H:i') }}</small></td>
                                    <td>{{ $order->user?->full_name ?? 'Tài khoản không còn hoạt động' }}</td>
                                    <td><span class="admin-status">{{ $order->order_status }}</span></td>
                                    <td class="text-end fw-semibold">{{ number_format((float) $order->total_amount, 0, ',', '.') }} ₫</td>
                                </tr>
                            @empty
                                <tr><td class="text-center text-secondary py-4" colspan="4">Chưa có đơn hàng.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <aside class="col-12 col-xl-4">
            <div class="admin-panel h-100">
                <div class="admin-panel-heading">
                    <div>
                        <h2>Cần chú ý</h2>
                        <p>Số lượng khả dụng không vượt quá {{ $lowStockThreshold }} sản phẩm</p>
                    </div>
                    @if (auth()->user()->hasPermission('manage_inventory'))
                        <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.inventory.index') }}">Tồn kho</a>
                    @endif
                </div>
                @forelse ($lowStock as $inventory)
                    <div class="admin-stock-row">
                        <span class="admin-stock-icon"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></span>
                        <span>
                            <strong>{{ $inventory->variant->product->name }}</strong>
                            <small>{{ $inventory->variant->variant_name }} · {{ $inventory->variant->sku }}</small>
                        </span>
                        <b>{{ max(0, $inventory->quantity - $inventory->reserved_quantity) }}</b>
                    </div>
                @empty
                    <div class="admin-empty-note">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        <span>Không có sản phẩm nào dưới ngưỡng tồn kho thấp.</span>
                    </div>
                @endforelse
                <div class="admin-review-notice">
                    <i class="bi bi-chat-square-text" aria-hidden="true"></i>
                    <span><strong>{{ number_format($statistics['pendingReviews']) }}</strong> đánh giá đang chờ duyệt</span>
                    @if (auth()->user()->hasPermission('manage_reviews'))
                        <a href="{{ route('admin.reviews.index') }}">Xem</a>
                    @endif
                </div>
            </div>
        </aside>
    </div>

    <div class="row g-4 mb-4">
        <section class="col-12 col-xl-6">
            <div class="admin-panel h-100">
                <div class="admin-panel-heading">
                    <div>
                        <h2>Chi tiết doanh thu {{ $revenueReportLabel }}</h2>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead><tr><th>{{ $reportPeriod === 'year' ? 'Tháng' : 'Ngày' }}</th><th class="text-end">Doanh thu</th></tr></thead>
                        <tbody>
                            @foreach ($revenueReport as $periodRevenue)
                                <tr>
                                    <td>{{ $periodRevenue['label'] }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($periodRevenue['revenue'], 0, ',', '.') }} ₫</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <section class="col-12 col-xl-6">
            <div class="admin-panel h-100">
                <div class="admin-panel-heading">
                    <div>
                        <h2>Sản phẩm bán chạy</h2>
                        <p>Top 5 theo số lượng trong 30 ngày gần nhất</p>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead><tr><th>Sản phẩm</th><th class="text-end">Đã bán</th><th class="text-end">Doanh thu</th></tr></thead>
                        <tbody>
                            @forelse ($bestSellingProducts as $product)
                                <tr>
                                    <td>{{ $product->name }}</td>
                                    <td class="text-end">{{ number_format((int) $product->quantity_sold) }}</td>
                                    <td class="text-end fw-semibold">{{ number_format((float) $product->revenue, 0, ',', '.') }} ₫</td>
                                </tr>
                            @empty
                                <tr><td class="text-center text-secondary py-4" colspan="3">Chưa có sản phẩm bán ra trong 30 ngày gần nhất.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const statusColors = ['#f59e0b', '#38bdf8', '#6366f1', '#22c55e', '#ef4444'];

            const prepareCanvas = function (canvas, height) {
                const width = canvas.clientWidth;
                if (width === 0) {
                    return null;
                }

                const scale = window.devicePixelRatio || 1;
                canvas.width = Math.round(width * scale);
                canvas.height = Math.round(height * scale);
                const ctx = canvas.getContext('2d');
                ctx.setTransform(scale, 0, 0, scale, 0, 0);

                return { ctx, width, height };
            };

            const drawRevenueChart = function () {
                const canvas = document.getElementById('admin-revenue-chart');
                if (!canvas) {
                    return;
                }

                const chart = prepareCanvas(canvas, 260);
                if (!chart) {
                    return;
                }

                const { ctx, width, height } = chart;
                const labels = JSON.parse(canvas.dataset.labels);
                const revenue = JSON.parse(canvas.dataset.revenue);
                const padding = { top: 20, right: 20, bottom: 38, left: 68 };
                const chartWidth = width - padding.left - padding.right;
                const chartHeight = height - padding.top - padding.bottom;
                const maxRevenue = Math.max(...revenue, 1);
                const gridCount = 4;

                ctx.font = '12px Be Vietnam Pro, sans-serif';
                ctx.textAlign = 'right';
                ctx.textBaseline = 'middle';
                ctx.strokeStyle = '#e5e7eb';
                ctx.fillStyle = '#6b7280';
                ctx.lineWidth = 1;

                for (let i = 0; i <= gridCount; i++) {
                    const y = padding.top + (chartHeight / gridCount) * i;
                    const value = maxRevenue - (maxRevenue / gridCount) * i;
                    ctx.beginPath();
                    ctx.moveTo(padding.left, y);
                    ctx.lineTo(width - padding.right, y);
                    ctx.stroke();
                    const tickLabel = maxRevenue >= 1000000
                        ? (value / 1000000).toLocaleString('vi-VN', { maximumFractionDigits: 1 }) + ' tr'
                        : maxRevenue >= 1000
                            ? Math.round(value / 1000).toLocaleString('vi-VN') + 'k'
                            : Math.round(value).toLocaleString('vi-VN');
                    ctx.fillText(tickLabel + ' ₫', padding.left - 8, y);
                }

                ctx.textAlign = 'center';
                ctx.textBaseline = 'top';
                ctx.fillStyle = '#374151';
                const step = chartWidth / labels.length;
                const visibleLabelCount = Math.max(1, Math.floor(chartWidth / 56));
                const labelStep = Math.max(1, Math.ceil(labels.length / visibleLabelCount));
                labels.forEach((label, index) => {
                    const x = padding.left + step * index + step / 2;
                    if (index % labelStep === 0 || index === labels.length - 1) {
                        ctx.fillText(label, x, height - 28);
                    }

                    const barHeight = (revenue[index] / maxRevenue) * chartHeight;
                    const barWidth = Math.min(48, step * 0.48);
                    const barX = x - barWidth / 2;
                    const barY = padding.top + chartHeight - barHeight;
                    if (barHeight > 0) {
                        ctx.fillStyle = '#0b5cad';
                        ctx.beginPath();
                        ctx.roundRect(barX, barY, barWidth, barHeight, 6);
                        ctx.fill();
                    }
                });
            };

            const drawOrdersChart = function () {
                const canvas = document.getElementById('admin-orders-chart');
                if (!canvas) {
                    return;
                }

                const chart = prepareCanvas(canvas, 220);
                if (!chart) {
                    return;
                }

                const { ctx, width, height } = chart;
                const statusValues = JSON.parse(canvas.dataset.values);

                const total = statusValues.reduce((sum, value) => sum + Number(value), 0);
                if (total === 0) {
                    ctx.fillStyle = '#9ca3af';
                    ctx.textAlign = 'center';
                    ctx.fillText('Chưa có đơn hàng', width / 2, height / 2);
                    return;
                }

                const centerX = width / 2;
                const centerY = height / 2;
                const radius = Math.min(width, height) * 0.34;
                let start = -Math.PI / 2;
                statusValues.forEach((value, index) => {
                    const slice = (Number(value) / total) * Math.PI * 2;
                    ctx.beginPath();
                    ctx.moveTo(centerX, centerY);
                    ctx.arc(centerX, centerY, radius, start, start + slice);
                    ctx.closePath();
                    ctx.fillStyle = statusColors[index];
                    ctx.fill();
                    start += slice;
                });
                ctx.beginPath();
                ctx.arc(centerX, centerY, radius * 0.58, 0, Math.PI * 2);
                ctx.fillStyle = '#fff';
                ctx.fill();
                ctx.fillStyle = '#111827';
                ctx.font = '700 22px Be Vietnam Pro, sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(total, centerX, centerY - 8);
                ctx.fillStyle = '#6b7280';
                ctx.font = '12px Be Vietnam Pro, sans-serif';
                ctx.fillText('đơn hàng', centerX, centerY + 14);
            };

            const drawCharts = function () {
                drawRevenueChart();
                drawOrdersChart();
            };

            drawCharts();
            window.addEventListener('resize', drawCharts);
        });
    </script>
@endsection
