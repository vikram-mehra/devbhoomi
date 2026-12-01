@php
    $displayTop = ($topProducts ?? collect())->take(12);
    if ($displayTop->isEmpty()) {
        $displayTop = ($trending ?? collect())->take(12);
    }
    $skelCount = min(4, $displayTop->count());
@endphp

@if($displayTop->isNotEmpty())
<style>
    .pro-top-products {
        position: relative;
    }
    .pro-top-products__skel {
        display: none;
    }
    .pro-top-products.is-pending .pro-top-products__skel {
        display: flex;
    }
    .pro-top-products.is-pending .pro-top-products__grid {
        position: absolute;
        left: 0;
        right: 0;
        top: 0;
        height: 0;
        overflow: hidden;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        margin: 0 !important;
    }
    .pro-top-products__skel-card {
        display: flex;
        flex-direction: column;
        height: 100%;
        min-height: 20rem;
        border: 1px solid #eee;
        border-radius: 8px;
        background: #fff;
        overflow: hidden;
        padding: calc(6px + (10 - 6) * ((100vw - 320px) / (1920 - 320)));
    }
</style>
<noscript>
    <style>
        .pro-top-products.is-pending .pro-top-products__skel { display: none !important; }
        .pro-top-products.is-pending .pro-top-products__grid {
            position: static !important;
            height: auto !important;
            overflow: visible !important;
            opacity: 1 !important;
            visibility: visible !important;
            pointer-events: auto !important;
        }
    </style>
</noscript>

<section class="mk-home-band mk-section cb-reveal" aria-labelledby="top-products-heading">
    <div class="cb-container">
        <div class="pro-section-head">
            <p class="pro-section-head__eyebrow">{{ __('Best of Devbhoomi') }}</p>
            <h2 class="pro-section-head__title" id="top-products-heading">{{ __('Top Products') }}</h2>
            <p class="pro-section-head__sub">{{ __('Our most popular Himalayan staples and organic favorites.') }}</p>
        </div>

        <div class="pro-top-products is-pending" id="topProductsWrap">
            {{-- Show only 4 skeleton cards until Top Products finish loading --}}
            <div class="row g-3 g-md-4 pro-top-products__skel" aria-hidden="true">
                @for($i = 0; $i < $skelCount; $i++)
                    <div class="col-6 col-md-4 col-lg-3">
                        <div class="pro-top-products__skel-card">
                            <div class="zm-pro-card__skel-media"></div>
                            <div class="zm-pro-card__skel-body">
                                <span class="zm-pro-card__skel-line zm-pro-card__skel-line--sm"></span>
                                <span class="zm-pro-card__skel-line"></span>
                                <span class="zm-pro-card__skel-line zm-pro-card__skel-line--md"></span>
                            </div>
                        </div>
                    </div>
                @endfor
            </div>

            <div class="row g-3 g-md-4 pro-top-products__grid">
                @foreach($displayTop as $product)
                    <div class="col-6 col-md-4 col-lg-3">
                        @include('market.partials.product-card', ['product' => $product])
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>

@push('scripts')
<script>
(function () {
    function initTopProductsLoader() {
        var wrap = document.getElementById('topProductsWrap');
        if (!wrap || !wrap.classList.contains('is-pending')) return;
        var grid = wrap.querySelector('.pro-top-products__grid');
        if (!grid) {
            wrap.classList.remove('is-pending');
            return;
        }

        var started = false;
        var revealed = false;

        function revealGrid() {
            if (revealed) return;
            revealed = true;
            grid.querySelectorAll('.zm-pro-card.is-loading').forEach(function (card) {
                var img = card.querySelector('.zm-pro-card__img--primary');
                if (!img || (img.complete && img.naturalWidth > 0)) {
                    card.classList.remove('is-loading');
                }
            });
            wrap.classList.remove('is-pending');
            if (typeof window.bindProductCardSkeletons === 'function') {
                window.bindProductCardSkeletons(grid);
            }
        }

        function startLoading() {
            if (started) return;
            started = true;

            var imgs = Array.prototype.slice.call(grid.querySelectorAll('.zm-pro-card__img--primary'));
            if (!imgs.length) {
                revealGrid();
                return;
            }

            var remaining = imgs.length;
            function onOneDone() {
                remaining -= 1;
                if (remaining <= 0) {
                    revealGrid();
                }
            }

            imgs.forEach(function (img) {
                if (img.complete && img.naturalWidth > 0) {
                    onOneDone();
                    return;
                }
                img.setAttribute('loading', 'eager');
                img.addEventListener('load', onOneDone, { once: true });
                img.addEventListener('error', onOneDone, { once: true });
            });

            window.setTimeout(revealGrid, 2500);
        }

        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                for (var i = 0; i < entries.length; i++) {
                    if (entries[i].isIntersecting) {
                        io.disconnect();
                        startLoading();
                        return;
                    }
                }
            }, { rootMargin: '400px 0px' });
            io.observe(wrap);
        } else {
            startLoading();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTopProductsLoader);
    } else {
        initTopProductsLoader();
    }
})();
</script>
@endpush
@endif
