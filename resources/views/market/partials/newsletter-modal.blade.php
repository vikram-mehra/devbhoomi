{{-- Newsletter Subscription Modal --}}
<div class="modal fade" id="newsletterModal" tabindex="-1" aria-labelledby="newsletterModalLabel" aria-hidden="true"
    data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content pro-news-popup">
            <div class="modal-body text-center position-relative">
                <button type="button" class="btn-close position-absolute top-0 end-0 m-2 js-news-dismiss"
                    data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                <p class="h5 mb-2" id="newsletterModalLabel">{{ __('Get 10% off your first order') }}</p>
                <p class="text-muted small mb-3">{{ __('Subscribe for deals, new arrivals and seasonal harvest updates.') }}</p>
                <form id="proNewsPopupForm" class="js-newsletter-form d-flex flex-column gap-2"
                    method="post" action="{{ route('newsletter.subscribe') }}" data-thanks="proNewsPopupThanks">
                    @csrf
                    <input type="hidden" name="source" value="popup">
                    <input type="email" name="email" required class="form-control rounded-pill"
                        placeholder="{{ __('Your email') }}" autocomplete="email" aria-label="{{ __('Email') }}">
                    <button type="submit" class="btn btn-primary rounded-pill">{{ __('Subscribe') }}</button>
                </form>
                <p id="proNewsPopupThanks" class="small text-success fw-semibold mt-3 mb-0" role="status" hidden></p>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        @if(!config('holiday.enabled'))
        var newsEl = document.getElementById('newsletterModal');
        if (newsEl) {
            newsEl.addEventListener('hidden.bs.modal', function () {
                localStorage.setItem('zm_news_popup', '1');
            });
        }
        if (!localStorage.getItem('zm_news_popup') && window.bootstrap && newsEl) {
            setTimeout(function () {
                new bootstrap.Modal(newsEl).show();
            }, 20000);
        }
        @endif
    })();

    // Newsletter sign-up for the footer and popup forms (QA FUI-007).
    // Posts to newsletter.subscribe; the forms also work as plain POSTs without JS.
    (function () {
        if (window.__dnNewsletterBound) return;
        window.__dnNewsletterBound = true;
        document.addEventListener('submit', function (e) {
            var form = e.target.closest ? e.target.closest('.js-newsletter-form') : null;
            if (!form || !window.fetch) return;
            e.preventDefault();
            if (form.getAttribute('data-busy') === '1') return;
            form.setAttribute('data-busy', '1');
            var btn = form.querySelector('[type="submit"]');
            if (btn) btn.disabled = true;
            var thanks = document.getElementById(form.getAttribute('data-thanks') || '');
            fetch(form.action, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
                credentials: 'same-origin'
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    if (!res.ok) {
                        var msg = (data && data.errors && data.errors.email && data.errors.email[0])
                            || (data && data.message) || 'Could not subscribe. Please try again.';
                        throw new Error(msg);
                    }
                    return data;
                });
            }).then(function (data) {
                try { localStorage.setItem('zm_news_popup', '1'); } catch (err) {}
                form.reset();
                form.setAttribute('hidden', '');
                if (thanks) {
                    if (data && data.message) thanks.textContent = data.message;
                    thanks.classList.remove('text-danger');
                    thanks.classList.add('text-success');
                    thanks.removeAttribute('hidden');
                }
            }).catch(function (err) {
                if (thanks) {
                    thanks.textContent = err.message;
                    thanks.classList.remove('text-success');
                    thanks.classList.add('text-danger');
                    thanks.removeAttribute('hidden');
                }
            }).finally(function () {
                form.removeAttribute('data-busy');
                if (btn) btn.disabled = false;
            });
        });
    })();
</script>
