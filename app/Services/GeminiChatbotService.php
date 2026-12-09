<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GeminiChatbotService
{
    public function __construct(private VNPayService $vnPayService) {}

    /**
     * @param  array<int, array<string, mixed>>  $history
     * @return array{reply: string, payment_url: ?string, order_code: ?string, history: array<int, array<string, mixed>>}
     */
    public function reply(?User $user, string $message, array $history = []): array
    {
        $apiKey = trim((string) config('services.gemini.api_key'));
        $model = trim((string) config('services.gemini.model', 'gemini-3-flash-preview'));

        if ($apiKey === '') {
            return [
                'reply' => 'Chatbot chưa được cấu hình `GEMINI_API_KEY` trong file `.env`. Vui lòng thêm `GEMINI_API_KEY=your_key` vào `.env` để kích hoạt trợ lý AI.',
                'payment_url' => null,
                'order_code' => null,
                'history' => $history,
            ];
        }

        $contents = array_slice($history, -14);
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ];

        $paymentUrl = null;
        $orderCode = null;
        $replyText = 'Xin lỗi, tôi chưa thể xử lý yêu cầu này lúc này.';

        for ($round = 0; $round < 4; $round++) {
            $response = Http::timeout(25)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
                    'systemInstruction' => [
                        'parts' => [['text' => $this->buildSystemInstruction($user)]],
                    ],
                    'contents' => $contents,
                    'tools' => [
                        ['functionDeclarations' => $this->toolDeclarations()],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.4,
                    ],
                ]);

            if (! $response->successful()) {
                $errorMsg = $response->json('error.message') ?? 'Không thể kết nối Gemini API.';

                return [
                    'reply' => 'Lỗi Gemini API: '.$errorMsg,
                    'payment_url' => $paymentUrl,
                    'order_code' => $orderCode,
                    'history' => $history,
                ];
            }

            $candidateContent = $response->json('candidates.0.content');
            if (! is_array($candidateContent) || empty($candidateContent['parts'])) {
                break;
            }

            $contents[] = $candidateContent;

            $functionCalls = [];
            $textParts = [];
            foreach ($candidateContent['parts'] as $part) {
                if (isset($part['functionCall'])) {
                    $functionCalls[] = $part['functionCall'];
                } elseif (isset($part['text'])) {
                    $textParts[] = $part['text'];
                }
            }

            if ($functionCalls === []) {
                if ($textParts !== []) {
                    $replyText = trim(implode("\n", $textParts));
                }
                break;
            }

            $functionResponseParts = [];
            foreach ($functionCalls as $call) {
                $name = (string) ($call['name'] ?? '');
                $args = is_array($call['args'] ?? null) ? $call['args'] : [];
                $result = $this->executeTool($user, $name, $args);

                if (isset($result['payment_url'])) {
                    $paymentUrl = (string) $result['payment_url'];
                }
                if (isset($result['order_code'])) {
                    $orderCode = (string) $result['order_code'];
                }

                $functionResponseParts[] = [
                    'functionResponse' => [
                        'name' => $name,
                        'response' => ['result' => $result],
                    ],
                ];
            }

            $contents[] = [
                'role' => 'user',
                'parts' => $functionResponseParts,
            ];
        }

        return [
            'reply' => $replyText,
            'payment_url' => $paymentUrl,
            'order_code' => $orderCode,
            'history' => array_slice($contents, -16),
        ];
    }

    private function buildSystemInstruction(?User $user): string
    {
        $userInfo = 'Khách hàng chưa đăng nhập (nếu khách muốn đặt hàng, hãy nhắc khách đăng nhập trước).';

        if ($user !== null) {
            $defaultAddress = $user->addresses()->where('is_default', true)->first()
                ?? $user->addresses()->latest()->first();

            $addressText = $defaultAddress !== null
                ? "Địa chỉ mặc định: Người nhận={$defaultAddress->receiver_name}, SĐT={$defaultAddress->phone}, Tỉnh/TP={$defaultAddress->province}, Quận/Huyện={$defaultAddress->district}, Phường/Xã={$defaultAddress->ward}, Địa chỉ chi tiết={$defaultAddress->detail_address}."
                : 'Khách chưa có địa chỉ giao hàng mặc định.';

            $userInfo = "Khách hàng đã đăng nhập: {$user->full_name} ({$user->email}). {$addressText}";
        }

        return <<<PROMPT
Bạn là trợ lý bán hàng AI của cửa hàng văn phòng phẩm Việt Thịnh.
Nhiệm vụ của bạn là tư vấn sản phẩm và hỗ trợ khách đặt mua bất kỳ sản phẩm nào qua cổng thanh toán VNPay.
Trả lời ngắn gọn, thân thiện bằng tiếng Việt.

Thông tin khách hiện tại:
{$userInfo}

Quy tắc bắt buộc:
1. Luôn dùng tool `search_products` để kiểm tra sản phẩm thật, giá thật, `variant_id` và tồn kho trước khi báo cho khách. Không tự bịa tên sản phẩm hay giá.
2. Trước khi gọi `create_vnpay_order`, bạn PHẢI có đủ: `variant_id`, `quantity`, `receiver_name`, `phone`, `province`, `district`, `ward`, `detail_address` (nếu khách đã có địa chỉ mặc định thì hỏi xác nhận dùng địa chỉ đó) và được khách xác nhận đặt hàng.
3. Khi `create_vnpay_order` thành công, thông báo mã đơn hàng và mời khách bấm nút thanh toán VNPay hiển thị ngay bên dưới.
PROMPT;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function toolDeclarations(): array
    {
        return [
            [
                'name' => 'search_products',
                'description' => 'Tìm kiếm sản phẩm văn phòng phẩm đang bán theo từ khóa để lấy variant_id, giá và tồn kho.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'keyword' => [
                            'type' => 'STRING',
                            'description' => 'Từ khóa tên sản phẩm cần tìm (ví dụ: bút bi, giấy A4, sổ tay).',
                        ],
                    ],
                    'required' => ['keyword'],
                ],
            ],
            [
                'name' => 'create_vnpay_order',
                'description' => 'Tạo đơn hàng cho 1 biến thể sản phẩm và trả về link thanh toán VNPay.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'variant_id' => ['type' => 'INTEGER', 'description' => 'ID biến thể sản phẩm'],
                        'quantity' => ['type' => 'INTEGER', 'description' => 'Số lượng mua (>= 1)'],
                        'receiver_name' => ['type' => 'STRING', 'description' => 'Tên người nhận'],
                        'phone' => ['type' => 'STRING', 'description' => 'Số điện thoại người nhận'],
                        'province' => ['type' => 'STRING', 'description' => 'Tỉnh / Thành phố'],
                        'district' => ['type' => 'STRING', 'description' => 'Quận / Huyện'],
                        'ward' => ['type' => 'STRING', 'description' => 'Phường / Xã'],
                        'detail_address' => ['type' => 'STRING', 'description' => 'Số nhà, tên đường'],
                        'coupon_code' => ['type' => 'STRING', 'description' => 'Mã giảm giá (nếu có)'],
                    ],
                    'required' => ['variant_id', 'quantity', 'receiver_name', 'phone', 'province', 'district', 'ward', 'detail_address'],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function executeTool(?User $user, string $name, array $args): array
    {
        if ($name === 'search_products') {
            return $this->searchProducts((string) ($args['keyword'] ?? ''));
        }

        if ($name === 'create_vnpay_order') {
            return $this->createVnpayOrder($user, $args);
        }

        return ['error' => 'Tool không tồn tại.'];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchProducts(string $keyword): array
    {
        $keyword = trim($keyword);

        $products = Product::query()
            ->where('status', 1)
            ->whereHas('category', static fn ($q) => $q->where('status', 1))
            ->when($keyword !== '', static fn ($q) => $q->where('name', 'like', '%'.$keyword.'%'))
            ->with(['variants' => static fn ($q) => $q->where('status', 1)->with('inventory')])
            ->limit(5)
            ->get(['id', 'name', 'slug']);

        $items = [];
        foreach ($products as $product) {
            foreach ($product->variants as $variant) {
                $available = $variant->inventory
                    ? max(0, $variant->inventory->quantity - $variant->inventory->reserved_quantity)
                    : 0;

                $items[] = [
                    'product_name' => $product->name,
                    'variant_id' => $variant->id,
                    'variant_name' => $variant->variant_name,
                    'price' => (float) $variant->price,
                    'available_quantity' => $available,
                    'url' => route('products.show', $product->slug),
                ];
            }
        }

        return ['products' => $items];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function createVnpayOrder(?User $user, array $args): array
    {
        if ($user === null) {
            return [
                'error' => 'UNAUTHENTICATED',
                'message' => 'Khách hàng chưa đăng nhập. Hãy yêu cầu khách đăng nhập trước khi tạo đơn VNPay.',
            ];
        }

        $variantId = (int) ($args['variant_id'] ?? 0);
        $quantity = max(1, (int) ($args['quantity'] ?? 1));

        try {
            $order = DB::transaction(function () use ($user, $variantId, $quantity, $args): Order {
                $variant = ProductVariant::query()
                    ->whereKey($variantId)
                    ->where('status', 1)
                    ->whereHas('product', static fn ($q) => $q->where('status', 1)
                        ->whereHas('category', static fn ($cq) => $cq->where('status', 1)))
                    ->with('product')
                    ->lockForUpdate()
                    ->first();

                if ($variant === null) {
                    throw new \RuntimeException('Sản phẩm hoặc biến thể không tồn tại hoặc đã ngừng bán.');
                }

                $inventory = Inventory::query()
                    ->where('variant_id', $variant->id)
                    ->lockForUpdate()
                    ->first();

                $available = $inventory ? max(0, $inventory->quantity - $inventory->reserved_quantity) : 0;
                if ($inventory === null || $quantity > $available) {
                    throw new \RuntimeException("Sản phẩm {$variant->product->name} chỉ còn {$available} sản phẩm trong kho.");
                }

                $address = $user->addresses()->firstOrCreate([
                    'receiver_name' => trim((string) $args['receiver_name']),
                    'phone' => trim((string) $args['phone']),
                    'province' => trim((string) $args['province']),
                    'district' => trim((string) $args['district']),
                    'ward' => trim((string) $args['ward']),
                    'detail_address' => trim((string) $args['detail_address']),
                ], [
                    'is_default' => ! $user->addresses()->where('is_default', true)->exists(),
                ]);

                $subtotal = (float) $variant->price * $quantity;
                $discount = 0.0;
                $coupon = null;
                $couponCode = trim((string) ($args['coupon_code'] ?? ''));

                if ($couponCode !== '') {
                    $coupon = Coupon::query()
                        ->where('code', $couponCode)
                        ->where('status', 1)
                        ->where('start_date', '<=', now())
                        ->where('end_date', '>=', now())
                        ->lockForUpdate()
                        ->first();

                    if ($coupon !== null && (float) $coupon->min_order_value <= $subtotal
                        && ($coupon->usage_limit === null || $coupon->used_count < $coupon->usage_limit)
                        && ($coupon->audience !== 'private' || $coupon->users()->whereKey($user->id)->exists())) {
                        $discount = $coupon->discount_type === 'percentage'
                            ? round($subtotal * (float) $coupon->discount_value / 100, 2)
                            : (float) $coupon->discount_value;

                        if ($coupon->max_discount !== null) {
                            $discount = min($discount, (float) $coupon->max_discount);
                        }
                        $discount = min($discount, $subtotal);
                    } else {
                        $coupon = null;
                    }
                }

                $total = max(0, $subtotal - $discount);
                $shippingAddress = implode(', ', [
                    $address->detail_address,
                    $address->ward,
                    $address->district,
                    $address->province,
                ]);

                $order = Order::query()->create([
                    'user_id' => $user->id,
                    'address_id' => $address->id,
                    'coupon_id' => $coupon?->id,
                    'order_code' => 'SS-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                    'subtotal' => number_format($subtotal, 2, '.', ''),
                    'discount_amount' => number_format($discount, 2, '.', ''),
                    'shipping_fee' => '0.00',
                    'total_amount' => number_format($total, 2, '.', ''),
                    'payment_method' => 'VNPAY',
                    'payment_status' => 'PENDING',
                    'order_status' => 'PENDING',
                    'note' => 'Đặt hàng qua AI Chatbot',
                    'receiver_name' => $address->receiver_name,
                    'receiver_phone' => $address->phone,
                    'shipping_address' => $shippingAddress,
                ]);

                $order->statusHistories()->create([
                    'previous_status' => null,
                    'new_status' => 'PENDING',
                    'changed_by_user_id' => $user->id,
                    'note' => 'Đơn hàng được tạo qua chatbot.',
                    'changed_at' => now(),
                ]);

                $order->items()->create([
                    'variant_id' => $variant->id,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->variant_name,
                    'sku' => $variant->sku,
                    'price' => $variant->price,
                    'quantity' => $quantity,
                    'subtotal' => number_format($subtotal, 2, '.', ''),
                ]);

                $inventory->quantity -= $quantity;
                $inventory->save();

                InventoryTransaction::query()->create([
                    'variant_id' => $variant->id,
                    'order_id' => $order->id,
                    'transaction_type' => 'EXPORT',
                    'quantity' => $quantity,
                    'note' => 'Đặt hàng qua AI Chatbot (VNPay).',
                ]);

                $order->payments()->create([
                    'transaction_code' => null,
                    'payment_method' => 'VNPAY',
                    'amount' => number_format($total, 2, '.', ''),
                    'status' => 'PENDING',
                    'paid_at' => null,
                ]);

                if ($coupon !== null) {
                    $coupon->increment('used_count');
                    $coupon->users()->whereKey($user->id)->updateExistingPivot($user->id, [
                        'used_at' => now(),
                    ]);
                }

                return $order;
            });

            return [
                'success' => true,
                'order_code' => $order->order_code,
                'total_amount' => (float) $order->total_amount,
                'payment_url' => $this->vnPayService->createPaymentUrl($order),
            ];
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }
}
