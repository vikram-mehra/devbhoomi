{{-- Cookie Consent Banner (QA FUI-019, PSEC-014) --}}
{{-- Consent defaults and the Meta Pixel loader live in layouts/market.blade.php <head>. --}}
<div id="cbCookie" class="cb-cookie" role="region" aria-label="{{ __('Cookie consent') }}" hidden>
    <span>{{ __('We use cookies for analytics and ads to improve your experience.') }} <a href="{{ route('legal.privacy') }}"
            class="text-decoration-underline">{{ __('Privacy') }}</a></span>
    <span class="d-inline-flex gap-2 flex-shrink-0">
        <button type="button" class="btn btn-outline-secondary btn-sm" id="cbCookieReject">{{ __('Reject') }}</button>
        <button type="button" class="cb-btn-gold btn-sm" id="cbCookieOk">{{ __('Accept') }}</button>
    </span>
</div>

<script>
    (function () {
        var bar = document.getElementById('cbCookie');
        if (!bar) return;

        function save(choice) {
            try {
                localStorage.setItem('cb_cookie_consent', choice);
                localStorage.removeItem('cb_cookie_ok');
            } catch (e) {}
            window.dnConsent = choice;
            var g = choice === 'granted' ? 'granted' : 'denied';
            if (typeof window.gtag === 'function') {
                gtag('consent', 'update', {
                    ad_storage: g, ad_user_data: g, ad_personalization: g, analytics_storage: g
                });
            }
            if (choice === 'granted' && typeof window.dnLoadMetaPixel === 'function') {
                window.dnLoadMetaPixel();
            }
            if (choice === 'denied' && typeof window.fbq === 'function') {
                fbq('consent', 'revoke');
            }
            bar.setAttribute('hidden', '');
        }

        if (!window.dnConsent) bar.removeAttribute('hidden');
        document.getElementById('cbCookieOk')?.addEventListener('click', function () { save('granted'); });
        document.getElementById('cbCookieReject')?.addEventListener('click', function () { save('denied'); });

        // Any link or button with data-cookie-settings reopens the banner so visitors can change their choice.
        document.addEventListener('click', function (e) {
            var t = e.target.closest ? e.target.closest('[data-cookie-settings]') : null;
            if (!t) return;
            e.preventDefault();
            bar.removeAttribute('hidden');
            document.getElementById('cbCookieReject')?.focus();
        });
    })();
</script>
