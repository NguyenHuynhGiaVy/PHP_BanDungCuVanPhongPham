<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class DashboardController extends Controller
{
    private const LOW_STOCK_THRESHOLD = 5;

    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user?->hasPermission('view_dashboard')) {
            if ($user?->hasPermission('manage_products')) {
                return redirect()->route('admin.products.index');
            }
            if ($user?->hasPermission('manage_categories')) {
                return redirect()->route('admin.categories.index');
            }
            if ($user?->hasPermission('manage_inventory')) {
                return redirect()->route('admin.inventory.index');
            }
            if ($user?->hasPermission('manage_orders')) {
                return redirect()->route('admin.orders.index');
            }
            if ($user?->hasPermission('manage_customers')) {
                return redirect()->route('admin.customers.index');
            }
            if ($user?->hasPermission('manage_coupons')) {
                return redirect()->route('admin.coupons.index');
            }
            if ($user?->hasPermission('manage_reviews')) {
                return redirect()->route('admin.reviews.index');
            }
            if ($user?->hasPermission('manage_staff')) {
                return redirect()->route('admin.staff.index');
            }
            if ($user?->hasPermission('manage_permissions')) {
                return redirect()->route('admin.permissions.index');
            }

            abort(403, 'Bạn không có quyền truy cập khu vực quản trị.');
        }
        $reportFilters = $request->validate([
            'period' => ['nullable', 'in:day,month,year'],
            'day' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        $reportingNow = Carbon::now();
        $reportPeriod = $reportFilters['period'] ?? 'month';
        $selectedDay = $reportFilters['day'] ?? $reportingNow->toDateString();
        $selectedMonth = $reportFilters['month'] ?? $reportingNow->format('Y-m');
        $selectedYear = (int) ($reportFilters['year'] ?? $reportingNow->year);
        $selectedDayDate = Carbon::parse($selectedDay);
        $selectedMonthDate = Carbon::parse($selectedMonth.'-01');
        $selectedYearDate = Carbon::parse($selectedYear.'-01-01');

        [$periodStart, $periodEnd, $revenueReportLabel, $revenueBuckets] = match ($reportPeriod) {
            'day' => [
                $selectedDayDate->copy()->startOfDay(),
                $selectedDayDate->copy()->endOfDay(),
                'ngày '.$selectedDayDate->format('d/m/Y'),
                collect([[
                    'key' => $selectedDayDate->toDateString(),
                    'label' => $selectedDayDate->format('d/m/Y'),
                ]]),
            ],
            'month' => [
                $selectedMonthDate->copy()->startOfMonth(),
                $selectedMonthDate->copy()->endOfMonth()->endOfDay(),
                'tháng '.$selectedMonthDate->format('m/Y'),
                collect(range(1, $selectedMonthDate->daysInMonth))
                    ->map(function (int $day) use ($selectedMonthDate): array {
                        $date = $selectedMonthDate->copy()->day($day);

                        return [
                            'key' => $date->toDateString(),
                            'label' => $date->format('d/m'),
                        ];
                    }),
            ],
            'year' => [
                $selectedYearDate->copy()->startOfYear(),
                $selectedYearDate->copy()->endOfYear()->endOfDay(),
                'năm '.$selectedYearDate->format('Y'),
                collect(range(1, 12))
                    ->map(function (int $month) use ($selectedYearDate): array {
                        $date = $selectedYearDate->copy()->month($month)->startOfMonth();

                        return [
                            'key' => $date->format('Y-m'),
                            'label' => 'T'.$month,
                        ];
                    }),
            ],
        };

        $revenueByDate = Order::query()
            ->where('payment_status', 'PAID')
            ->where('order_status', '!=', 'CANCELLED')
            ->whereBetween('created_at', [$periodStart, $periodEnd])
            ->selectRaw('DATE(created_at) as revenue_date, SUM(total_amount) as revenue')
            ->groupByRaw('DATE(created_at)')
            ->get()
            ->keyBy('revenue_date');

        $revenueReport = $revenueBuckets
            ->map(function (array $bucket) use ($reportPeriod, $revenueByDate): array {
                if ($reportPeriod === 'year') {
                    $revenue = $revenueByDate
                        ->filter(static fn (object $dailyRevenue): bool => substr($dailyRevenue->revenue_date, 0, 7) === $bucket['key'])
                        ->sum('revenue');
                } else {
                    $revenue = $revenueByDate->get($bucket['key'])?->revenue ?? 0;
                }

                return [
                    'label' => $bucket['label'],
                    'revenue' => (float) $revenue,
                ];
            });

        $revenueTotal = (float) $revenueReport->sum('revenue');
        $bestSellingStart = $reportingNow->copy()->startOfDay()->subDays(29);
        $bestSellingProducts = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('orders.payment_status', 'PAID')
            ->where('orders.order_status', '!=', 'CANCELLED')
            ->whereBetween('orders.created_at', [$bestSellingStart, $reportingNow])
            ->select('products.id', 'products.name')
            ->selectRaw('SUM(order_items.quantity) as quantity_sold')
            ->selectRaw('SUM(order_items.subtotal) as revenue')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('quantity_sold')
            ->orderBy('products.name')
            ->limit(5)
            ->get();

        $orderStatusCounts = collect([
            'PENDING',
            'PROCESSING',
            'SHIPPED',
            'DELIVERED',
            'CANCELLED',
        ])->mapWithKeys(fn (string $status): array => [
            $status => Order::query()->where('order_status', $status)->count(),
        ]);

        return view('admin.dashboard', [
            'statistics' => [
                'products' => Product::query()->count(),
                'categories' => Category::query()->count(),
                'brands' => Brand::query()->count(),
                'suppliers' => Supplier::query()->count(),
                'customers' => User::query()
                    ->whereHas('role', static fn (Builder $query): Builder => $query->where('name', 'CUSTOMER'))
                    ->count(),
                'orders' => Order::query()->count(),
                'revenue' => Order::query()
                    ->where('payment_status', 'PAID')
                    ->where('order_status', '!=', 'CANCELLED')
                    ->sum('total_amount'),
                'pendingReviews' => Review::query()->where('status', 0)->count(),
            ],
            'recentOrders' => Order::query()
                ->with('user:id,full_name,email')
                ->latest('id')
                ->limit(8)
                ->get(),
            'lowStock' => Inventory::query()
                ->with('variant.product')
                ->whereRaw('(quantity - reserved_quantity) <= ?', [self::LOW_STOCK_THRESHOLD])
                ->orderByRaw('(quantity - reserved_quantity) asc')
                ->limit(10)
                ->get(),
            'lowStockThreshold' => self::LOW_STOCK_THRESHOLD,
            'reportPeriod' => $reportPeriod,
            'selectedDay' => $selectedDay,
            'selectedMonth' => $selectedMonth,
            'selectedYear' => $selectedYear,
            'revenueReportLabel' => $revenueReportLabel,
            'revenueReport' => $revenueReport,
            'revenueTotal' => $revenueTotal,
            'bestSellingProducts' => $bestSellingProducts,
            'orderStatusCounts' => $orderStatusCounts,
        ]);
    }

    public function exportExcel(): Response
    {
        $orders = Order::query()
            ->with('user:id,full_name,email')
            ->latest('id')
            ->get();

        $html = '<html><head><meta charset="UTF-8"></head><body>';
        $html .= '<table border="1">';
        $html .= '<tr><th colspan="7">BÁO CÁO THỐNG KÊ ĐƠN HÀNG</th></tr>';
        $html .= '<tr><th>Mã đơn</th><th>Khách hàng</th><th>Email</th><th>Thanh toán</th><th>Trạng thái</th><th>Tổng tiền</th><th>Ngày tạo</th></tr>';

        foreach ($orders as $order) {
            $html .= '<tr>';
            $html .= '<td>'.e($order->order_code).'</td>';
            $html .= '<td>'.e($order->user?->full_name ?? '').'</td>';
            $html .= '<td>'.e($order->user?->email ?? '').'</td>';
            $html .= '<td>'.e($order->payment_status).'</td>';
            $html .= '<td>'.e($order->order_status).'</td>';
            $html .= '<td>'.number_format((float) $order->total_amount, 0, ',', '.').' ₫</td>';
            $html .= '<td>'.$order->created_at->format('d/m/Y H:i').'</td>';
            $html .= '</tr>';
        }

        $html .= '</table></body></html>';

        return response($html, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="bao-cao-don-hang-'.now()->format('Y-m-d').'.xls"',
        ]);
    }
}
