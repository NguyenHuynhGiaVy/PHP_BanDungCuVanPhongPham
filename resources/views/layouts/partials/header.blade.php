<header class="store-main-header py-3">
    <div class="container">
        <div class="row align-items-center g-3">
            <!-- Logo (Trái) - Rộng rãi để logo to đẹp -->
            <div class="col-lg-3 col-6">
                <x-store.brand-logo />
            </div>

            <!-- Search (Nằm ngay cạnh Logo, kéo dài) -->
            <div class="col-lg-5 d-none d-lg-block">
                <div
                    class="store-search-wrapper"
                    data-product-search
                    data-suggestions-url="{{ route('search.suggestions') }}">
                    <form class="store-search d-flex" action="{{ route('search') }}" method="GET" role="search">
                        <input
                            class="form-control border-0"
                            id="store-search"
                            type="search"
                            name="q"
                            value="{{ request('q') }}"
                            placeholder="Tìm kiếm sản phẩm..."
                            autocomplete="off"
                            aria-autocomplete="list"
                            aria-controls="store-search-suggestions-desktop"
                            aria-expanded="false">
                        <button class="btn px-4" type="submit" aria-label="Tìm kiếm">
                            <i class="bi bi-search" aria-hidden="true"></i>
                        </button>
                    </form>
                    <div
                        class="store-search-suggestions d-none"
                        id="store-search-suggestions-desktop"
                        data-product-search-suggestions
                        role="listbox"
                        aria-label="Gợi ý sản phẩm"></div>
                </div>

                <!-- 3 tiêu chí nằm ngay sát dưới thanh tìm kiếm -->
                <div class="d-flex align-items-center gap-3 mt-1 store-search-sub-badges">
                    <div class="d-flex align-items-center gap-1">
                        <i class="bi bi-award"></i>
                        <span>Sản phẩm chính hãng</span>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <i class="bi bi-truck"></i>
                        <span>Trợ phí vận chuyển</span>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <i class="bi bi-check2-circle"></i>
                        <span>Hỗ trợ xuất VAT</span>
                    </div>
                </div>
            </div>

            <!-- Actions (Phải) -->
            <div class="col-lg-4 col-6 d-flex justify-content-end align-items-center gap-3 gap-xl-4">
                <!-- Hotline -->
                <div class="d-none d-xl-flex align-items-center gap-2 text-dark">
                    <i class="bi bi-telephone fs-4 text-primary"></i>
                    <div class="d-flex flex-column lh-1">
                        <small style="font-size: 0.7rem; color: #64748b;">Hotline</small>
                        <strong style="font-size: 0.9rem; color: #1e293b;">1900 1288</strong>
                    </div>
                </div>

                <!-- Account -->
                @auth
                <a class="store-header-action" href="{{ auth()->user()->isStaffOrAdmin() ? route('admin.dashboard') : route('account.show') }}">
                    <i class="bi bi-person fs-4"></i>
                    <span class="d-none d-xl-block">{{ auth()->user()->isStaffOrAdmin() ? 'Quản trị' : 'Tài khoản' }}</span>
                </a>
                @else
                <a class="store-header-action" href="{{ route('login') }}">
                    <i class="bi bi-person fs-4"></i>
                    <span class="d-none d-xl-block">Đăng nhập</span>
                </a>
                @endauth
                @if (! auth()->check() || ! auth()->user()->isStaffOrAdmin())
                    <div class="dropdown">
                        <button
                            class="store-header-action position-relative border-0 bg-transparent p-0"
                            id="store-alerts-toggle"
                            type="button"
                            data-bs-toggle="dropdown"
                            data-bs-auto-close="outside"
                            aria-expanded="false"
                            aria-label="Thông báo và voucher"
                            title="Thông báo và voucher">
                            <i class="bi bi-bell fs-4" aria-hidden="true"></i>
                            @if ($headerAlertCount > 0)
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem;">
                                    {{ $headerAlertCount > 99 ? '99+' : $headerAlertCount }}
                                </span>
                            @endif
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-0 store-alert-menu" aria-labelledby="store-alerts-toggle">
                            <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                                <strong class="small">Thông báo mới</strong>
                                @if ($unreadNotificationCount > 0)
                                    <span class="badge rounded-pill bg-danger">{{ $unreadNotificationCount }} chưa đọc</span>
                                @endif
                            </div>
                            <div class="store-alert-list">
                                @forelse ($headerNotifications as $notification)
                                    <a class="store-alert-item {{ $notification->read_at === null ? 'is-unread' : '' }}" href="{{ route('account.show') }}">
                                        <i class="bi {{ ! empty($notification->data['order_id']) ? 'bi-box-seam' : 'bi-ticket-perforated' }} text-primary" aria-hidden="true"></i>
                                        <span class="flex-grow-1">
                                            <strong>{{ $notification->data['message'] ?? 'Bạn có thông báo mới.' }}</strong>
                                            @if (! empty($notification->data['code']))
                                                <code class="d-block">{{ $notification->data['code'] }}</code>
                                            @endif
                                            <small>{{ $notification->created_at->diffForHumans() }}</small>
                                        </span>
                                        @if ($notification->read_at === null)
                                            <span class="store-alert-unread-dot" aria-label="Chưa đọc"></span>
                                        @endif
                                    </a>
                                @empty
                                    <p class="small text-secondary text-center px-3 py-3 mb-0">
                                        @auth
                                            Chưa có thông báo mới.
                                        @else
                                            Đăng nhập để xem thông báo đơn hàng và ưu đãi riêng.
                                        @endauth
                                    </p>
                                @endforelse
                            </div>

                            <div class="px-3 py-2 border-top">
                                <strong class="small"><i class="bi bi-ticket-perforated text-danger me-1" aria-hidden="true"></i>Voucher đang áp dụng</strong>
                                @forelse ($headerCoupons as $coupon)
                                    @php
                                        $isCouponClaimed = in_array($coupon->id, $claimedHeaderCouponIds, true);
                                    @endphp
                                    <div class="store-alert-coupon">
                                        <span class="flex-grow-1">
                                            <strong>{{ $coupon->code }}</strong>
                                            <small class="d-block text-secondary">
                                                @if ($coupon->discount_type === 'percentage')
                                                    Giảm {{ rtrim(rtrim(number_format((float) $coupon->discount_value, 2, '.', ''), '0'), '.') }}%
                                                @else
                                                    Giảm {{ number_format((float) $coupon->discount_value, 0, ',', '.') }}đ
                                                @endif
                                                · HSD {{ $coupon->end_date?->format('d/m/Y') }}
                                            </small>
                                        </span>
                                        @auth
                                            <button
                                                type="button"
                                                class="btn btn-sm {{ $isCouponClaimed ? 'btn-success' : 'btn-outline-danger' }} claim-coupon-btn"
                                                data-claim-url="{{ route('coupons.claim', $coupon) }}"
                                                @disabled($isCouponClaimed)>
                                                {{ $isCouponClaimed ? 'Đã nhận' : 'Nhận' }}
                                            </button>
                                        @else
                                            <a class="btn btn-sm btn-outline-danger" href="{{ route('login') }}">Nhận</a>
                                        @endauth
                                    </div>
                                @empty
                                    <p class="small text-secondary mt-2 mb-0">Hiện chưa có voucher mới.</p>
                                @endforelse
                            </div>

                            <div class="d-flex justify-content-between gap-2 px-3 py-2 border-top small">
                                @auth
                                    <a href="{{ route('account.show') }}">Xem tất cả thông báo</a>
                                @else
                                    <a href="{{ route('login') }}">Đăng nhập</a>
                                @endauth
                                <a href="{{ route('home') }}#khuyen-mai-voucher">Tất cả voucher</a>
                            </div>
                        </div>
                    </div>
                @endif

                <!-- Cart -->
                <a class="store-header-action" href="{{ route('cart.index') }}">
                    <span class="position-relative d-inline-flex align-items-center justify-content-center">
                        <i class="bi bi-cart2 fs-3"></i>
                        @if ($cartItemCount > 0)
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem; min-width: 18px; height: 18px; padding: 0 4px; display: inline-flex; align-items: center; justify-content: center; transform: translate(-10%, -20%) !important;">
                            {{ $cartItemCount }}
                        </span>
                        @endif
                    </span>
                    <span class="d-none d-xl-block ms-1">Giỏ hàng</span>
                </a>
            </div>

            <!-- Search Mobile -->
            <div class="col-12 d-lg-none mt-2">
                <div
                    class="store-search-wrapper"
                    data-product-search
                    data-suggestions-url="{{ route('search.suggestions') }}">
                    <form class="store-search d-flex" action="{{ route('search') }}" method="GET" role="search">
                        <input
                            class="form-control border-0"
                            type="search"
                            name="q"
                            value="{{ request('q') }}"
                            placeholder="Tìm kiếm sản phẩm..."
                            autocomplete="off"
                            aria-autocomplete="list"
                            aria-controls="store-search-suggestions-mobile"
                            aria-expanded="false">
                        <button class="btn px-3" type="submit" aria-label="Tìm kiếm">
                            <i class="bi bi-search" aria-hidden="true"></i>
                        </button>
                    </form>
                    <div
                        class="store-search-suggestions d-none"
                        id="store-search-suggestions-mobile"
                        data-product-search-suggestions
                        role="listbox"
                        aria-label="Gợi ý sản phẩm"></div>
                </div>
            </div>
        </div>
    </div>
</header>
