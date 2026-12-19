
<div id="auth-modal" class="fixed inset-0 z-[100] hidden">
    <div class="absolute inset-0 bg-black/40 dark:bg-black/60 backdrop-blur-sm" onclick="closeAuthModal()"></div>
    <div class="relative flex items-center justify-center min-h-screen px-4">
        <div class="bg-white dark:bg-[#0a0a0f] rounded-2xl shadow-2xl w-full max-w-md overflow-hidden transform transition-all">

            <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-gray-800">
                <h2 id="auth-modal-title" class="text-xl font-semibold text-gray-900 dark:text-white">Log in</h2>
                <button onclick="closeAuthModal()" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="p-6">
                
                <form id="login-form" method="POST" action="<?php echo e(route('login')); ?>">
                    <?php echo csrf_field(); ?>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Email</label>
                            <input type="email" name="email" required autocomplete="email" class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Password</label>
                            <input type="password" name="password" required autocomplete="current-password" class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>
                        <div class="flex items-center justify-between">
                            <label class="flex items-center gap-2">
                                <input type="checkbox" name="remember" class="rounded border-gray-300 dark:border-gray-700 text-purple-600 focus:ring-purple-500">
                                <span class="text-sm text-gray-600 dark:text-gray-400">Remember me</span>
                            </label>
                        </div>
                        <input type="hidden" name="g-recaptcha-response" data-recaptcha-field value="">
                        <?php if(config('services.recaptcha.enabled') && config('services.recaptcha.site_key') && strtolower((string) config('services.recaptcha.version', 'v2')) === 'v2'): ?>
                            <div class="g-recaptcha" data-sitekey="<?php echo e(config('services.recaptcha.site_key')); ?>"></div>
                        <?php endif; ?>
                        <div id="login-recaptcha-status" class="hidden text-xs text-purple-600 dark:text-purple-400"></div>
                        <div id="login-error" class="hidden text-sm text-red-500 bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-lg p-3"></div>
                        <button type="submit" class="w-full bg-purple-600 hover:bg-purple-700 text-white py-2.5 rounded-lg text-sm font-medium transition shadow-sm shadow-purple-600/25">
                            Log in
                        </button>
                    </div>
                </form>

                
                <form id="register-form" method="POST" action="<?php echo e(route('register')); ?>" class="hidden">
                    <?php echo csrf_field(); ?>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Name</label>
                            <input type="text" name="name" required class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Email</label>
                            <input type="email" name="email" required autocomplete="email" class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Password</label>
                            <input type="password" name="password" required minlength="8" autocomplete="new-password" class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Confirm Password</label>
                            <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>
                        <input type="hidden" name="g-recaptcha-response" data-recaptcha-field value="">
                        <?php if(config('services.recaptcha.enabled') && config('services.recaptcha.site_key') && strtolower((string) config('services.recaptcha.version', 'v2')) === 'v2'): ?>
                            <div class="g-recaptcha" data-sitekey="<?php echo e(config('services.recaptcha.site_key')); ?>"></div>
                        <?php endif; ?>
                        <div id="register-recaptcha-status" class="hidden text-xs text-purple-600 dark:text-purple-400"></div>
                        <div id="register-error" class="hidden text-sm text-red-500 bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-lg p-3"></div>
                        <button type="submit" class="w-full bg-purple-600 hover:bg-purple-700 text-white py-2.5 rounded-lg text-sm font-medium transition shadow-sm shadow-purple-600/25">
                            Create account
                        </button>
                    </div>
                </form>
            </div>

            <div class="px-6 pb-6">
                <p id="auth-switch-text" class="text-center text-sm text-gray-500 dark:text-gray-400">
                    Don't have an account?
                    <button onclick="switchToRegister()" class="text-purple-600 dark:text-purple-400 font-medium hover:text-purple-700 dark:hover:text-purple-300">Sign up</button>
                </p>
            </div>
        </div>
    </div>
</div>

<?php $__env->startPush('scripts'); ?>
<script>
function clearAuthRecaptcha(formId, statusId) {
    const form = document.getElementById(formId);
    const field = form ? form.querySelector('[data-recaptcha-field]') : null;
    if (field) field.value = '';
    const status = document.getElementById(statusId);
    if (status) status.classList.add('hidden');
    if (window.resetRecaptcha) window.resetRecaptcha(form);
}

function openAuthModal(mode) {
    const modal = document.getElementById('auth-modal');
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    if (window.initRecaptchaWidgets) {
        window.initRecaptchaWidgets().catch(function () {});
    } else if (window.ensureRecaptcha) {
        window.ensureRecaptcha().catch(function () {});
    }
    if (mode === 'register') {
        switchToRegister();
    } else {
        switchToLogin();
    }
}

function closeAuthModal() {
    const modal = document.getElementById('auth-modal');
    modal.classList.add('hidden');
    document.body.style.overflow = '';
    document.getElementById('login-error').classList.add('hidden');
    document.getElementById('register-error').classList.add('hidden');
    clearAuthRecaptcha('login-form', 'login-recaptcha-status');
    clearAuthRecaptcha('register-form', 'register-recaptcha-status');
}

function switchToLogin() {
    clearAuthRecaptcha('login-form', 'login-recaptcha-status');
    clearAuthRecaptcha('register-form', 'register-recaptcha-status');
    document.getElementById('login-form').classList.remove('hidden');
    document.getElementById('register-form').classList.add('hidden');
    document.getElementById('auth-modal-title').textContent = 'Log in';
    document.getElementById('auth-switch-text').innerHTML = 'Don\'t have an account? <button onclick="switchToRegister()" class="text-purple-600 dark:text-purple-400 font-medium hover:text-purple-700 dark:hover:text-purple-300">Sign up</button>';
}

function switchToRegister() {
    clearAuthRecaptcha('login-form', 'login-recaptcha-status');
    clearAuthRecaptcha('register-form', 'register-recaptcha-status');
    document.getElementById('login-form').classList.add('hidden');
    document.getElementById('register-form').classList.remove('hidden');
    document.getElementById('auth-modal-title').textContent = 'Create account';
    document.getElementById('auth-switch-text').innerHTML = 'Already have an account? <button onclick="switchToLogin()" class="text-purple-600 dark:text-purple-400 font-medium hover:text-purple-700 dark:hover:text-purple-300">Log in</button>';
}

function showAuthError(errorEl, data, fallback) {
    if (data && data.errors) {
        errorEl.textContent = Object.values(data.errors).flat().join('. ');
    } else {
        errorEl.textContent = (data && (data.message || data.error)) || fallback;
    }
    errorEl.classList.remove('hidden');
}

function submitAuthForm(form, action, errorEl, fallback) {
    if (!window.setPendingForm(form)) return Promise.resolve();

    errorEl.classList.add('hidden');
    const recaptchaField = form.querySelector('[data-recaptcha-field]');
    const statusId = form.id === 'login-form' ? 'login-recaptcha-status' : 'register-recaptcha-status';
    const statusEl = document.getElementById(statusId);

    return window.getRecaptchaToken(action, form).then(function (token) {
        if (window.recaptchaEnabled && recaptchaField) {
            recaptchaField.value = token;
        }
        if (statusEl && window.recaptchaVersion !== 'v2') {
            statusEl.textContent = 'Verifying request...';
            statusEl.classList.remove('hidden');
        }

        const formData = Object.fromEntries(new FormData(form));
        if (window.recaptchaEnabled && token && !formData['g-recaptcha-response']) {
            formData['g-recaptcha-response'] = token;
        }

        return fetch(form.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
            },
            body: JSON.stringify(formData),
        }).then(async function (res) {
            if (res.ok) {
                window.location.reload();
                return;
            }
            const data = await res.json().catch(() => ({}));
            showAuthError(errorEl, data, fallback);
            if (window.recaptchaVersion === 'v2' && window.resetRecaptcha) window.resetRecaptcha(form);
        });
    }).catch(function (error) {
        errorEl.textContent = error && error.message ? error.message : fallback;
        errorEl.classList.remove('hidden');
        if (window.recaptchaVersion === 'v2' && window.resetRecaptcha) window.resetRecaptcha(form);
    }).finally(function () {
        if (recaptchaField && window.recaptchaVersion !== 'v2') recaptchaField.value = '';
        if (statusEl) statusEl.classList.add('hidden');
        window.clearPendingForm(form);
    });
}

document.getElementById('login-form').addEventListener('submit', function (e) {
    e.preventDefault();
    submitAuthForm(this, 'login', document.getElementById('login-error'), 'Invalid credentials.');
});

document.getElementById('register-form').addEventListener('submit', function (e) {
    e.preventDefault();
    submitAuthForm(this, 'register', document.getElementById('register-error'), 'Registration failed.');
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAuthModal();
});
</script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\xampp8.5\htdocs\Animex\resources\views/layouts/partials/auth-modals.blade.php ENDPATH**/ ?>