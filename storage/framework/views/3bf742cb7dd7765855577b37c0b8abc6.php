<div id="cookie-banner" class="hidden fixed inset-x-0 bottom-0 z-[90] p-4">
    <div class="max-w-4xl mx-auto bg-white dark:bg-[#14141c] border border-gray-200 dark:border-gray-700/60 rounded-2xl shadow-lg px-4 py-4 sm:px-5 flex flex-col sm:flex-row items-start sm:items-center gap-4">
        <p class="text-sm text-gray-600 dark:text-gray-300">
            We use cookies to keep you signed in and improve your experience.
            <a href="<?php echo e(route('privacy')); ?>" class="text-purple-600 dark:text-purple-400 hover:underline">Privacy Policy</a>
        </p>
        <div class="flex items-center gap-2 sm:ml-auto shrink-0">
            <button type="button" id="cookie-decline" class="px-3 py-2 text-sm rounded-lg text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-white/5 transition">Decline</button>
            <button type="button" id="cookie-accept" class="px-4 py-2 text-sm font-medium rounded-lg bg-purple-600 text-white hover:bg-purple-700 transition">Accept</button>
        </div>
    </div>
</div>
<?php $__env->startPush('scripts'); ?>
<script>
(function () {
    var key = 'cookie_consent';
    var banner = document.getElementById('cookie-banner');
    if (!banner || localStorage.getItem(key)) return;
    banner.classList.remove('hidden');
    function set(value) { localStorage.setItem(key, value); banner.classList.add('hidden'); }
    document.getElementById('cookie-accept').addEventListener('click', function () { set('accepted'); });
    document.getElementById('cookie-decline').addEventListener('click', function () { set('declined'); });
})();
</script>
<?php $__env->stopPush(); ?>
<?php /**PATH C:\xampp8.5\htdocs\Animex\resources\views\layouts\partials\cookie-banner.blade.php ENDPATH**/ ?>