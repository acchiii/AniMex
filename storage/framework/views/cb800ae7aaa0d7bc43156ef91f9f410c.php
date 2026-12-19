

<?php $__env->startSection('title', 'Import Anime'); ?>
<?php $__env->startSection('page-title', 'Import Anime'); ?>

<?php $__env->startSection('header-actions'); ?>
<a href="<?php echo e(route('admin.anime.index')); ?>" class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200 text-sm transition hidden">&larr; Back to Anime</a>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('content'); ?>
<form action="<?php echo e(route('admin.import.search')); ?>" method="GET" class="mb-6" onsubmit="return window.setPendingForm(this)">
    <div class="flex gap-3">
        <input
            type="text"
            name="q"
            value="<?php echo e($query ?? ''); ?>"
            placeholder="Search anime or leave empty for popular..."
            class="flex-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-4 py-2.5 text-sm text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-purple-600"
        >
        <button type="submit" class="bg-purple-600 hover:bg-purple-700 px-6 py-2.5 rounded-lg text-sm font-medium transition">Search</button>
    </div>
</form>

<?php if(! empty($error)): ?>
    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 dark:border-red-900/50 dark:bg-red-950/40 p-4 text-sm text-red-800 dark:text-red-200">
        <p class="font-semibold">Anime catalog request failed.</p>
        <p class="mt-1 break-words"><?php echo e($error); ?></p>
    </div>
<?php elseif(($query ?? '') !== '' && ($source ?? 'jikan') === 'anilist'): ?>
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 dark:border-amber-900/50 dark:bg-amber-950/40 p-4 text-sm text-amber-800 dark:text-amber-200">
        Jikan is unavailable, showing AniList results instead.
    </div>
<?php endif; ?>

<?php if(isset($parsed) && count($parsed) > 0): ?>
    <div class="flex items-center justify-between mb-3">
        <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">
            <?php echo e(!empty($popular) && ($query ?? '') === '' ? 'Popular Anime' : 'Search Results'); ?>

        </h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">Source: <?php echo e(strtoupper($source ?? 'jikan')); ?></p>
    </div>
    <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl overflow-hidden">
        <div class="divide-y divide-gray-200 dark:divide-gray-800">
            <?php $__currentLoopData = $parsed; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php ($existing = ($existingByMalId[$item['mal_id']] ?? null)); ?>
                <div class="flex items-center gap-4 px-5 py-4">
                    <img
                        src="<?php echo e($item['image']); ?>"
                        class="w-16 h-24 rounded-lg object-cover flex-shrink-0 bg-gray-100 dark:bg-gray-800"
                        alt="<?php echo e($item['title']); ?>"
                    >
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-900 dark:text-gray-100"><?php echo e($item['title_english'] ?: $item['title']); ?></p>
                        <?php if(($item['title_english'] ?? null) && $item['title'] !== $item['title_english']): ?>
                            <p class="text-xs text-gray-600 dark:text-gray-400 truncate"><?php echo e($item['title']); ?></p>
                        <?php endif; ?>
                        <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">
                            <?php echo e($item['type']); ?> &middot; <?php echo e($item['episodes']); ?> eps &middot; Score: <?php echo e($item['score']); ?> &middot; <?php echo e($item['status']); ?>

                        </p>
                        <?php if($existing): ?>
                            <p class="text-xs text-green-600 dark:text-green-400 mt-1">Already imported</p>
                        <?php endif; ?>
                    </div>
                    <?php if($existing): ?>
                        <a href="<?php echo e(route('admin.anime.edit', $existing->id)); ?>" class=" hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-800 dark:text-gray-200 px-4 py-2 rounded-lg text-sm font-medium transition">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
     fill="none" stroke="currentColor" stroke-width="2"
     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  <path d="M12 20h9" />
  <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z" />
</svg>
                        </a>
                    <?php else: ?>
                        <form action="<?php echo e(route('admin.import.anime', $item['mal_id'])); ?>" method="POST" onsubmit="return window.setPendingForm(this)">
                            <?php echo csrf_field(); ?>
                            <?php if(($source ?? 'jikan') === 'anilist' && ! empty($item['anilist_id'])): ?>
                                <input type="hidden" name="anilist_id" value="<?php echo e($item['anilist_id']); ?>">
                            <?php endif; ?>
                            <button type="submit" class="hover:bg-purple-700 px-4 py-2 rounded-lg text-sm font-medium transition">
                                  <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
     fill="none" stroke="currentColor" stroke-width="2"
     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
  <polyline points="7 10 12 15 17 10" />
  <line x1="12" y1="15" x2="12" y2="3" />
</svg>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>
<?php elseif(($query ?? '') !== '' && empty($error)): ?>
    <div class="text-center py-16 text-gray-600 dark:text-gray-400">
        <p class="text-lg">No results found for "<?php echo e($query); ?>".</p>
    </div>
<?php endif; ?>
<?php $__env->stopSection(); ?>


<?php echo $__env->make('layouts.admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\xampp8.5\htdocs\Animex\resources\views\admin\jikan\search.blade.php ENDPATH**/ ?>