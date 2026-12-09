@extends('layouts.store')

@section('title', 'Việt Thịnh | Văn phòng phẩm & thiết bị văn phòng chính hãng')

@section('content')
<div class="container py-4">
    <!-- 1. HERO SECTION (VUÔNG VỨC) -->
    <section class="hero-grid">
        <div id="mainHeroCarousel" class="carousel slide hero-main carousel-fade" data-bs-ride="carousel" data-bs-interval="4000">
            <div class="carousel-indicators">
                <button type="button" data-bs-target="#mainHeroCarousel" data-bs-slide-to="0" class="active"></button>
                <button type="button" data-bs-target="#mainHeroCarousel" data-bs-slide-to="1"></button>
            </div>
            <div class="carousel-inner h-100 rounded-0 overflow-hidden shadow-sm">
                <div class="carousel-item active h-100">
                    <img src="{{ asset('images/banners/banner-ngang-1.png') }}" class="d-block w-100 h-100 object-fit-contain" alt="Banner 1">
                </div>
                <div class="carousel-item h-100">
                    <img src="{{ asset('images/banners/banner-ngang-2.png') }}" class="d-block w-100 h-100 object-fit-contain" alt="Banner 2">
                </div>
            </div>
            <button class="carousel-control-prev" type="button" data-bs-target="#mainHeroCarousel" data-bs-slide="prev">
                <span class="carousel-control-prev-icon"></span>
            </button>
            <button class="carousel-control-next" type="button" data-bs-target="#mainHeroCarousel" data-bs-slide="next">
                <span class="carousel-control-next-icon"></span>
            </button>
        </div>
        <div class="hero-side">
            <a href="{{ route('products.index') }}" class="hero-side-banner border-0 bg-transparent overflow-hidden">
                <img src="{{ asset('images/banners/christmas-tree.gif') }}" class="w-100 h-100 object-fit-contain" alt="Banner 1">
            </a>
            <a href="{{ route('about') }}" class="hero-side-banner border-0 bg-transparent overflow-hidden">
                <img src="{{ asset('images/banners/santa.gif') }}" class="w-100 h-100 object-fit-contain" alt="Banner 2">
            </a>
        </div>
    </section>

    <!-- 2. DANH MỤC SẢN PHẨM -->
    @if ($categories->isNotEmpty())
    <section class="home-section">
        <div class="home-section-header">
            <h2 class="home-section-title">Danh mục sản phẩm</h2>
        </div>
        <div class="bg-white border rounded-2 overflow-hidden shadow-sm">
            <div class="row row-cols-3 row-cols-sm-4 row-cols-md-6 row-cols-lg-8 g-0">
                @foreach ($categories as $category)
                @php
                $categorySlugGifs = [
                    'bia-ho-so' => 'images/categories/book.gif',
                    'but-bi' => 'images/categories/ballpoint-pen.gif',
                    'but-chi-go' => 'images/categories/pencil.gif',
                    'but-ky' => 'images/categories/signature-pen.gif',
                    'but-long' => 'images/categories/marker.gif',
                    'but-viet' => 'images/categories/ballpoint-pen.gif',
                    'bang-keo-va-keo-dan' => 'images/categories/glue.gif',
                    'bang-ten-va-day-deo-the' => 'images/categories/nametag.gif',
                ];
                $catNameLower = \Illuminate\Support\Str::lower($category->name);
                $gifPath = $categorySlugGifs[$category->slug] ?? match (true) {
                    \Illuminate\Support\Str::contains($catNameLower, ['bút chì']) => 'images/categories/pencil.gif',
                    \Illuminate\Support\Str::contains($catNameLower, ['bút ký']) => 'images/categories/signature-pen.gif',
                    \Illuminate\Support\Str::contains($catNameLower, ['bút lông']) => 'images/categories/marker.gif',
                    \Illuminate\Support\Str::contains($catNameLower, ['bút']) => 'images/categories/ballpoint-pen.gif',
                    \Illuminate\Support\Str::contains($catNameLower, ['keo']) => 'images/categories/glue.gif',
                    \Illuminate\Support\Str::contains($catNameLower, ['bảng tên', 'thẻ']) => 'images/categories/nametag.gif',
                    default => 'images/categories/book.gif',
                };
                @endphp
                <div class="col border-end border-bottom">
                    <a href="{{ route('products.category', $category) }}" class="d-flex flex-column align-items-center justify-content-center p-3 text-decoration-none text-center h-100 hover-bg-light transition">
                        <div class="rounded-circle overflow-hidden d-flex align-items-center justify-content-center mb-2 bg-light" style="width: 60px; height: 60px;">
                            <img src="{{ asset($gifPath) }}" alt="{{ $category->name }}" class="w-100 h-100 object-fit-cover">
                        </div>
                        <span class="text-dark mt-1 lh-sm" style="font-size: 0.8rem;">{{ $category->name }}</span>
                    </a>
                </div>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    <!-- 2.5. MÃ KHUYẾN MÃI CÔNG KHAI -->
    @if ($publicCoupons->isNotEmpty())
    <section class="home-section" id="khuyen-mai-voucher">
        <div class="home-section-header">
            <h2 class="home-section-title text-success"><i class="bi bi-ticket-perforated-fill"></i> Mã Giảm Giá Đang Áp Dụng</h2>
        </div>
        <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
            @foreach ($publicCoupons as $coupon)
            <div class="col">
                <div class="card border-danger border-opacity-25 shadow-sm h-100 bg-white">
                    <div class="card-body d-flex align-items-center justify-content-between gap-3">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-1 fw-bold fs-6">{{ $coupon->code }}</span>
                                <span class="fw-bold text-dark small">
                                    @if ($coupon->discount_type === 'percentage')
                                        Giảm {{ rtrim(rtrim(number_format((float) $coupon->discount_value, 2, '.', ''), '0'), '.') }}%
                                    @else
                                        Giảm {{ number_format((float) $coupon->discount_value, 0, ',', '.') }}đ
                                    @endif
                                </span>
                            </div>
                            <div class="text-muted" style="font-size: 0.78rem;">
                                @if ((float) $coupon->min_order_value > 0)
                                    Đơn tối thiểu {{ number_format((float) $coupon->min_order_value, 0, ',', '.') }}đ
                                @else
                                    Áp dụng cho mọi đơn hàng
                                @endif
                                @if ($coupon->max_discount !== null && $coupon->discount_type === 'percentage')
                                    · Tối đa {{ number_format((float) $coupon->max_discount, 0, ',', '.') }}đ
                                @endif
                            </div>
                            <div class="text-muted mt-1" style="font-size: 0.74rem;">
                                HSD: {{ $coupon->end_date?->format('d/m/Y') }}
                            </div>
                        </div>
                        @php
                            $isClaimed = in_array($coupon->id, $claimedCouponIds ?? [], true);
                        @endphp
                        @auth
                            <button
                                type="button"
                                class="btn btn-sm flex-shrink-0 claim-coupon-btn {{ $isClaimed ? 'btn-success' : 'btn-outline-danger' }}"
                                data-claim-url="{{ route('coupons.claim', $coupon) }}"
                                @disabled($isClaimed)
                            >
                                <i class="bi {{ $isClaimed ? 'bi-check2' : 'bi-gift' }}"></i> {{ $isClaimed ? 'Đã nhận' : 'Nhận mã' }}
                            </button>
                        @else
                            <a href="{{ route('login') }}" class="btn btn-sm btn-outline-danger flex-shrink-0">
                                <i class="bi bi-gift"></i> Nhận mã
                            </a>
                        @endauth
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </section>
    @endif

    <!-- 2.6. SẢN PHẨM KHUYẾN MÃI -->
    @if ($promotionalProducts->isNotEmpty())
    <section class="home-section" id="khuyen-mai">
        <div class="home-section-header">
            <h2 class="home-section-title text-danger"><i class="bi bi-percent"></i> Sản Phẩm Khuyến Mãi</h2>
            <a href="{{ route('products.index') }}" class="home-view-all">Xem tất cả <i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-2 g-md-3">
            @foreach ($promotionalProducts->take(8) as $product)
            <div class="col"><x-store.product-card :product="$product" /></div>
            @endforeach
        </div>
    </section>
    @endif

    <!-- 2.7. SẢN PHẨM NỔI BẬT -->
    @if ($featuredProducts->isNotEmpty())
    <section class="home-section" id="san-pham-noi-bat">
        <div class="home-section-header">
            <h2 class="home-section-title text-warning"><i class="bi bi-award-fill"></i> Sản Phẩm Nổi Bật</h2>
            <a href="{{ route('products.index') }}" class="home-view-all">Xem tất cả <i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-2 g-md-3">
            @foreach ($featuredProducts as $product)
                <div class="col"><x-store.product-card :product="$product" /></div>
            @endforeach
        </div>
    </section>
    @endif

    <!-- 3. SẢN PHẨM BÁN CHẠY (GRID + ADS BÊN PHẢI) -->
    <section class="home-section" id="ban-chay">
        <div class="home-section-header">
            <h2 class="home-section-title text-danger"><i class="bi bi-fire"></i> Sản Phẩm Bán Chạy</h2>
            <a href="{{ route('products.index', ['sort' => 'newest']) }}" class="home-view-all">Xem tất cả <i class="bi bi-chevron-right"></i></a>
        </div>

        <div class="row g-3">
            {{-- Cột sản phẩm bên trái --}}
            <div class="col-12 col-lg-9">
                <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-2 g-md-3">
                    @if ($bestSellingProducts->isNotEmpty())
                    @foreach ($bestSellingProducts->take(8) as $product)
                    <div class="col"><x-store.product-card :product="$product" /></div>
                    @endforeach
                    @else
                    @foreach ($newProducts->take(8) as $product)
                    <div class="col"><x-store.product-card :product="$product" /></div>
                    @endforeach
                    @endif
                </div>
            </div>

            {{-- Cột ảnh quảng cáo bên phải --}}
            <div class="col-lg-3 d-none d-lg-flex align-items-center">
                <a href="{{ route('products.index', ['sort' => 'price_asc']) }}" class="d-block w-100 rounded-3 overflow-hidden shadow-sm">
                    <img src="{{ asset('images/banners/banner-doc.png') }}" class="w-100 h-auto d-block" alt="Quảng cáo Flash Sale">
                </a>
            </div>
        </div>
    </section>

    <!-- 4. SẢN PHẨM MỚI VỀ -->
    @if ($newProducts->isNotEmpty())
    <section class="home-section" id="san-pham">
        <div class="home-section-header">
            <h2 class="home-section-title text-primary"><i class="bi bi-stars"></i> Sản Phẩm Mới Nhất</h2>
            <a href="{{ route('products.index', ['sort' => 'newest']) }}" class="home-view-all">Xem tất cả <i class="bi bi-chevron-right"></i></a>
        </div>

        <div class="row g-3 flex-row-reverse">
            {{-- Cột sản phẩm bên phải --}}
            <div class="col-12 col-lg-9">
                <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-2 g-md-3">
                    @foreach ($newProducts->take(8) as $product)
                    <div class="col"><x-store.product-card :product="$product" /></div>
                    @endforeach
                </div>
            </div>

            {{-- Cột ảnh quảng cáo bên trái --}}
            <div class="col-lg-3 d-none d-lg-flex align-items-center">
                <a href="{{ route('about') }}" class="d-block w-100 rounded-3 overflow-hidden shadow-sm">
                    <img src="{{ asset('images/banners/banner-doc.png') }}" class="w-100 h-auto d-block" alt="Quảng cáo Văn Phòng">
                </a>
            </div>
        </div>
    </section>
    @endif

    <!-- 5. ẢNH QUẢNG CÁO -->
    <section class="mb-4 mt-2">
        <a href="{{ route('contact') }}" class="d-block w-100 rounded-3 overflow-hidden shadow-sm">
            <img src="{{ asset('images/banners/banner-ngang-3.png') }}" class="w-100 d-block" alt="Giải pháp văn phòng doanh nghiệp" style="height: 280px; object-fit: fill;">
        </a>
    </section>

    <!-- 6. ĐỐI TÁC CHÍNH HÃNG -->
    @if ($brands->isNotEmpty())
    <section class="home-section text-center">
        <div class="home-section-header justify-content-center border-0 mb-3">
            <h2 class="home-section-title text-center" style="font-size: 1.1rem;">ĐỐI TÁC CHÍNH HÃNG</h2>
        </div>
        <div class="brand-marquee">
            <div class="brand-track">
                @for ($loopCount = 0; $loopCount < 2; $loopCount++)
                    @foreach ($brands as $brand)
                    <div class="brand-item">
                    @if ($brand->logo)
                    <img src="{{ str_starts_with($brand->logo, 'http') ? $brand->logo : asset($brand->logo) }}" alt="{{ $brand->name }}" style="max-height: 38px; max-width: 110px; object-fit: contain;">
                    @else
                    <span class="fw-bold fs-6 text-dark">{{ $brand->name }}</span>
                    @endif
            </div>
            @endforeach
            @endfor
        </div>
</div>
</section>
@endif
</div>
@endsection