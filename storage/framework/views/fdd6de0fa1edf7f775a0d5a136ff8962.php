
<div id="admin-auth-modal" class="fixed inset-0 z-[110] hidden">
    <div class="absolute inset-0 bg-black/40 dark:bg-black/60 backdrop-blur-sm" onclick="closeAdminAuthModal()"></div>

    <div class="relative flex items-center justify-center min-h-screen px-4">
        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-2xl w-full max-w-md overflow-hidden transform transition-all">
            <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-gray-800">
                <h2 id="admin-auth-modal-title" class="text-xl font-semibold text-gray-900 dark:text-white">Admin Login</h2>
                <button onclick="closeAdminAuthModal()" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 transition" aria-label="Close">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="p-6">
                <form id="admin-login-form" method="POST" action="<?php echo e(route('admin.login.post')); ?>">
                    <?php echo csrf_field(); ?>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Email</label>
                            <input type="email" name="email" required class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">Password</label>
                            <input type="password" name="password" required class="w-full bg-gray-50 dark:bg-white/5 border border-gray-300 dark:border-gray-700 rounded-lg px-3.5 py-2.5 text-sm text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-purple-500 transition">
                        </div>

                        <input type="hidden" name="g-recaptcha-response" data-recaptcha-field value="">
                        <?php if(config('services.recaptcha.enabled') && config('services.recaptcha.site_key') && strtolower((string) config('services.recaptcha.version', 'v2')) === 'v2'): ?>
                            <div class="g-recaptcha" data-sitekey="<?php echo e(config('services.recaptcha.site_key')); ?>"></div>
                        <?php endif; ?>
                        <div id="admin-login-recaptcha-status" class="hidden text-xs text-purple-600 dark:text-purple-400"></div>
                        <div id="admin-login-error" data-recaptcha-error class="hidden text-sm text-red-500 bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-lg p-3"></div>

                        <button type="submit" class="w-full bg-purple-600 hover:bg-purple-700 text-white py-2.5 rounded-lg text-sm font-medium transition shadow-sm shadow-purple-600/25">
                            Sign in as Admin
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php $__env->startPush('scripts'); ?>
<script>
function openAdminAuthModal() {
    const modal = document.getElementById('admin-auth-modal');
    if (!modal) return;
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    if (window.initRecaptchaWidgets) { window.initRecaptchaWidgets().catch(function () {}); } else if (window.ensureRecaptcha) { window.ensureRecaptcha().catch(function () {}); }
}

function closeAdminAuthModal() {
    const modal = document.getElementById('admin-auth-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    document.body.style.overflow = '';
    const errorEl = document.getElementById('admin-login-error');
    if (errorEl) errorEl.classList.add('hidden');
    const form = document.getElementById('admin-login-form');
    const field = form ? form.querySelector('[data-recaptcha-field]') : null;
    if (field) field.value = '';
    const statusEl = document.getElementById('admin-login-recaptcha-status');
    if (statusEl) statusEl.classList.add('hidden');
    if (window.resetRecaptcha) window.resetRecaptcha(form);
}

function showAdminAuthError(errorEl, data, fallback) {
    if (data && data.errors) {
        errorEl.textContent = Object.values(data.errors).flat().join('. ');
    } else {
        errorEl.textContent = (data && (data.message || data.error)) || fallback;
    }
    errorEl.classList.remove('hidden');
}

document.getElementById('admin-login-form').addEventListener('submit', function (e) {
    e.preventDefault();

    const form = this;
    if (!window.setPendingForm(form)) return;

    const errorEl = document.getElementById('admin-login-error');
    const statusEl = document.getElementById('admin-login-recaptcha-status');
    const recaptchaField = form.querySelector('[data-recaptcha-field]');
    errorEl.classList.add('hidden');

    window.getRecaptchaToken('admin_login', form).then(function (token) {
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
            showAdminAuthError(errorEl, data, 'Invalid credentials.');
            if (window.recaptchaVersion === 'v2' && window.resetRecaptcha) window.resetRecaptcha(form);
        });
    }).catch(function (error) {
        errorEl.textContent = error && error.message ? error.message : 'reCAPTCHA verification failed. Please try again.';
        errorEl.classList.remove('hidden');
        if (window.recaptchaVersion === 'v2' && window.resetRecaptcha) window.resetRecaptcha(form);
    }).finally(function () {
        if (recaptchaField && window.recaptchaVersion !== 'v2') recaptchaField.value = '';
        if (statusEl) statusEl.classList.add('hidden');
        window.clearPendingForm(form);
    });
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeAdminAuthModal();
    }
});

<?php if(session('admin_login_error')): ?>
    (function(){
        const modal = document.getElementById('admin-auth-modal');
        if (modal) modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        const errorEl = document.getElementById('admin-login-error');
        if (errorEl) {
            errorEl.textContent = <?php echo json_encode(session('admin_login_error'), 15, 512) ?>;
            errorEl.classList.remove('hidden');
        }
    })();
<?php endif; ?>
</script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\xampp8.5\htdocs\Animex\resources\views\layouts\partials\admin-auth-modals.blade.php ENDPATH**/ ?>