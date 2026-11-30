<?php $__env->startPush('scripts'); ?>
<script>
(function () {
    window.recaptchaSiteKey = '<?php echo e(config('services.recaptcha.site_key')); ?>';
    window.recaptchaEnabled = <?php echo e(config('services.recaptcha.enabled') ? 'true' : 'false'); ?>;
    let recaptchaLoadPromise = null;

    window.ensureRecaptcha = function () {
        if (!window.recaptchaEnabled) return Promise.resolve();
        if (typeof grecaptcha !== 'undefined' && typeof grecaptcha.ready === 'function') return Promise.resolve();
        if (recaptchaLoadPromise) return recaptchaLoadPromise;

        recaptchaLoadPromise = new Promise(function (resolve, reject) {
            const script = document.createElement('script');
            script.src = 'https://www.google.com/recaptcha/api.js?render=' + window.recaptchaSiteKey;
            script.async = true;
            script.defer = true;
            script.onload = function () {
                if (typeof grecaptcha === 'undefined') {
                    recaptchaLoadPromise = null;
                    reject(new Error('reCAPTCHA is unavailable. Please refresh and try again.'));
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

    window.getRecaptchaToken = function (action) {
        return window.ensureRecaptcha().then(function () {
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

    window.submitStandaloneAuthForm = function (form, action, errorId) {
        const errorEl = document.getElementById(errorId);
        if (!errorEl) return;

        errorEl.classList.add('hidden');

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

        window.getRecaptchaToken(action).then(submit).catch(function (error) {
            errorEl.textContent = error && error.message ? error.message : 'reCAPTCHA verification failed. Please try again.';
            errorEl.classList.remove('hidden');
            window.clearPendingForm(form);
        });
    };
})();
</script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\xampp\htdocs\AniMex\resources\views\layouts\partials\recaptcha.blade.php ENDPATH**/ ?>