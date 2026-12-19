<?php $__env->startPush('scripts'); ?>
<script>
(function () {
    window.recaptchaSiteKey = <?php echo json_encode(config('services.recaptcha.site_key'), 15, 512) ?>;
    window.recaptchaEnabled = <?php echo json_encode((bool) config('services.recaptcha.enabled'), 15, 512) ?>;
    window.recaptchaVersion = <?php echo json_encode(strtolower((string) config('services.recaptcha.version', 'v2')), 512) ?>;
    let recaptchaLoadPromise = null;
    let widgetIdByForm = new WeakMap();

    function isV2() { return window.recaptchaVersion !== 'v3'; }

    window.ensureRecaptcha = function () {
        if (!window.recaptchaEnabled) return Promise.resolve();
        if (typeof grecaptcha !== 'undefined') {
            if (!isV2() && typeof grecaptcha.ready === 'function') return Promise.resolve();
            if (isV2() && typeof grecaptcha.render === 'function') return Promise.resolve();
        }
        if (recaptchaLoadPromise) return recaptchaLoadPromise;

        recaptchaLoadPromise = new Promise(function (resolve, reject) {
            const script = document.createElement('script');
            const src = isV2()
                ? 'https://www.google.com/recaptcha/api.js?render=explicit'
                : 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(window.recaptchaSiteKey || '');
            script.src = src;
            script.async = true;
            script.defer = true;
            script.onload = function () {
                if (typeof grecaptcha === 'undefined') {
                    recaptchaLoadPromise = null;
                    reject(new Error('reCAPTCHA is unavailable. Please refresh and try again.'));
                    return;
                }
                if (isV2()) {
                    const wait = function () {
                        if (typeof grecaptcha.render === 'function') return resolve();
                        setTimeout(wait, 20);
                    };
                    wait();
                    return;
                }
                resolve();
            };
            script.onerror = function () {
                recaptchaLoadPromise = null;
                reject(new Error('reCAPTCHA is unavailable. Please refresh and try again.'));
            };
            document.head.appendChild(script);
        });

        return recaptchaLoadPromise;
    };

    function renderWidgets() {
        if (!window.recaptchaEnabled || !isV2() || typeof grecaptcha === 'undefined' || typeof grecaptcha.render !== 'function') return;
        document.querySelectorAll('.g-recaptcha[data-sitekey]').forEach(function (el) {
            if (el.dataset.recaptchaRendered === '1') return;
            if (!el.dataset.sitekey) return;
            try {
                const id = grecaptcha.render(el, {
                    sitekey: el.dataset.sitekey,
                    theme: el.dataset.theme || (document.documentElement.classList.contains('dark') ? 'dark' : 'light'),
                    callback: function (token) {
                        const form = el.closest('form');
                        if (!form) return;
                        const input = form.querySelector('input[name="g-recaptcha-response"]');
                        if (input) input.value = token || '';
                        const err = form.querySelector('[data-recaptcha-error]');
                        if (err) err.classList.add('hidden');
                    },
                    'expired-callback': function () {
                        const form = el.closest('form');
                        const input = form ? form.querySelector('input[name="g-recaptcha-response"]') : null;
                        if (input) input.value = '';
                    }
                });
                el.dataset.recaptchaRendered = '1';
                const form = el.closest('form');
                if (form) widgetIdByForm.set(form, id);
            } catch (e) {
                // ignore duplicate render attempts
            }
        });
    }

    window.initRecaptchaWidgets = function () {
        if (!window.recaptchaEnabled || !isV2()) return Promise.resolve();
        return window.ensureRecaptcha().then(function () {
            renderWidgets();
        });
    };

    window.getRecaptchaToken = function (action, form) {
        if (!window.recaptchaEnabled) return Promise.resolve('');
        return window.ensureRecaptcha().then(function () {
            if (isV2()) {
                renderWidgets();
                let token = '';
                if (form) {
                    const input = form.querySelector('input[name="g-recaptcha-response"]');
                    token = input ? input.value : '';
                    if (!token && typeof grecaptcha !== 'undefined' && typeof grecaptcha.getResponse === 'function') {
                        const wid = widgetIdByForm.get(form);
                        token = typeof wid === 'number' ? grecaptcha.getResponse(wid) : '';
                        if (input && token) input.value = token;
                    }
                }
                if (!token) {
                    return Promise.reject(new Error('Please complete the captcha.'));
                }
                return token;
            }

            return new Promise(function (resolve, reject) {
                const timeout = setTimeout(function () {
                    reject(new Error('reCAPTCHA timed out. Please try again.'));
                }, 8000);

                grecaptcha.ready(function () {
                    let execution;
                    try {
                        execution = grecaptcha.execute(window.recaptchaSiteKey, { action: action });
                    } catch (e) {
                        clearTimeout(timeout);
                        reject(new Error('reCAPTCHA verification failed. Please try again.'));
                        return;
                    }

                    Promise.resolve(execution).then(function (token) {
                        clearTimeout(timeout);
                        if (!token) {
                            reject(new Error('reCAPTCHA verification failed. Please try again.'));
                            return;
                        }
                        resolve(token);
                    }).catch(function () {
                        clearTimeout(timeout);
                        reject(new Error('reCAPTCHA verification failed. Please try again.'));
                    });
                });
            });
        });
    };

    window.resetRecaptcha = function (form) {
        if (!window.recaptchaEnabled || !isV2() || typeof grecaptcha === 'undefined') return;
        try {
            const wid = form ? widgetIdByForm.get(form) : undefined;
            if (typeof wid === 'number' && typeof grecaptcha.reset === 'function') grecaptcha.reset(wid);
        } catch (e) {}
        if (form) {
            const input = form.querySelector('input[name="g-recaptcha-response"]');
            if (input) input.value = '';
        }
    };

    window.submitStandaloneAuthForm = function (form, action, errorId) {
        const errorEl = document.getElementById(errorId);
        if (errorEl) errorEl.classList.add('hidden');

        const submit = function (token) {
            if (!window.setPendingForm(form)) return;

            if (window.recaptchaEnabled) {
                let hiddenInput = form.querySelector('input[name="g-recaptcha-response"]');
                if (!hiddenInput) {
                    hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'g-recaptcha-response';
                    form.appendChild(hiddenInput);
                }
                hiddenInput.value = token;
            }

            form.submit();
        };

        if (!window.recaptchaEnabled) {
            submit('');
            return;
        }

        window.getRecaptchaToken(action, form).then(submit).catch(function (error) {
            if (errorEl) {
                errorEl.textContent = error && error.message ? error.message : 'reCAPTCHA verification failed. Please try again.';
                errorEl.classList.remove('hidden');
            }
            window.clearPendingForm(form);
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { window.initRecaptchaWidgets().catch(function(){}); });
    } else {
        window.initRecaptchaWidgets().catch(function(){});
    }
})();
</script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\xampp8.5\htdocs\Animex\resources\views/layouts/partials/recaptcha.blade.php ENDPATH**/ ?>