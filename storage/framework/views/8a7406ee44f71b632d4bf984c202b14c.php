

<?php $__env->startSection('page-title', 'Anime'); ?>

<?php $__env->startSection('header-actions'); ?>
    <a href="<?php echo e(route('admin.anime.create')); ?>" class="px-3 py-2 rounded-lg text-sm bg-purple-600/10 text-purple-400 border border-purple-600/20 hover:bg-purple-600/20 hover:text-purple-300 transition">
        Create Anime
    </a>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('content'); ?>
    <div class="flex items-center justify-between gap-4 mb-6 flex-wrap">
        <div>
            <h2 class="text-lg font-semibold">Anime Manager</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">Manage your anime catalog</p>
        </div>

        <form method="GET" action="<?php echo e(route('admin.anime.index')); ?>" class="flex items-center gap-2">
            <input
                type="text"
                name="q"
                value="<?php echo e(request('q')); ?>"
                placeholder="Search anime..."
                class="w-64 max-w-full rounded-lg border border-gray-200 dark:border-gray-800 bg-white/70 dark:bg-gray-900/30 px-3 py-2 text-sm text-gray-900 dark:text-gray-100 placeholder:text-gray-400 focus:outline-none focus:ring-2 focus:ring-purple-500/30"
            />
            <button type="submit" class="px-3 py-2 rounded-lg text-sm bg-gray-800/70 text-gray-200 hover:bg-gray-800 transition border border-gray-700/60 dark:bg-gray-800/60 dark:text-gray-100 dark:border-gray-700/60">
                Search
            </button>
            <?php if(request('q')): ?>
                <a href="<?php echo e(route('admin.anime.index')); ?>" class="px-3 py-2 rounded-lg text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 transition">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800 bg-white/70 dark:bg-gray-900/30">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-950/40">
                <tr class="text-left text-gray-600 dark:text-gray-300">
                    <th class="px-4 py-3 font-medium">Cover</th>
                    <th class="px-4 py-3 font-medium">Title</th>
                    <th class="px-4 py-3 font-medium hidden md:block">Type</th>
                    <th class="px-4 py-3 font-medium hidden md:block">Status</th>
                    <th class="px-4 py-3 font-medium">Episodes</th>
                    <th class="px-4 py-3 font-medium hidden md:block">Year</th>
                    <th class="px-4 py-3 font-medium hidden md:block">Created</th>
                    <th class="px-4 py-3 font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200/70 dark:divide-gray-800">
                <?php $__empty_1 = true; $__currentLoopData = $anime; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-gray-50/60 dark:hover:bg-gray-950/30 transition">
                        <td class="px-4 py-3">
                            <?php
                                $cover = $item->cover_image ? $item->cover_image : null;
                            ?>
                            <?php if($cover): ?>
                                <img src="<?php echo e($cover); ?>" alt="<?php echo e($item->title); ?>" class="w-12 h-16 object-cover rounded-md border border-gray-200 dark:border-gray-800" />
                            <?php else: ?>
                                <div class="w-12 h-16 rounded-md bg-gray-200 dark:bg-gray-800 border border-gray-200 dark:border-gray-800"></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-900 dark:text-gray-100"><?php echo e($item->title_english); ?></div>
                            <?php if(!empty($item->title_english)): ?>
                                <div class="text-xs text-gray-500 dark:text-gray-400 hidden lg:block"><?php echo e($item->title); ?></div>
                            <?php endif; ?>
                            <?php if(!empty($item->slug)): ?>
                                <div class="text-xs text-gray-400 dark:text-gray-500 hidden">/<?php echo e($item->slug); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200 hidden md:block"><?php echo e($item->type); ?></td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200 hidden md:block"><?php echo e($item->status); ?></td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200">
                            <div><?php echo e($item->episodes_count ?? 0); ?></div>
                            <div class="text-xs text-gray-500"><?php echo e($item->episode_rows_count ?? 0); ?> loaded</div>
                        </td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200 hidden md:block"><?php echo e($item->year); ?></td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200 hidden md:block"><?php echo e(optional($item->created_at)->format('Y-m-d')); ?></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2 flex-wrap">
                                <a href="<?php echo e(route('admin.anime.edit', $item)); ?>" class="px-2 py-1.5 rounded-lg text-xs bg-purple-600/10 text-purple-400 border border-purple-600/20 hover:bg-purple-600/20 hover:text-purple-300 transition" aria-label="Edit">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 20h9" />
                                        <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z" />
                                    </svg>
                                </a>
                                <a href="<?php echo e(route('admin.anime.episodes', $item)); ?>" class="px-2 py-1.5 rounded-lg text-xs bg-gray-800/70 text-gray-200 border border-gray-700/60 hover:bg-gray-800 transition dark:bg-gray-800/60 dark:text-gray-100 dark:border-gray-700/60" aria-label="Episodes">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M8 6h13" />
                                        <path d="M8 12h13" />
                                        <path d="M8 18h13" />
                                        <path d="M3 6h.01" />
                                        <path d="M3 12h.01" />
                                        <path d="M3 18h.01" />
                                    </svg>
                                </a>

                                <form method="POST" action="<?php echo e(route('admin.anime.destroy', $item)); ?>" onsubmit="return confirm('Delete <?php echo e(addslashes($item->title)); ?>?')">
                                    <?php echo csrf_field(); ?>
                                    <?php echo method_field('DELETE'); ?>
                                    <button type="submit" class="px-2 py-1.5 rounded-lg text-xs bg-red-600/10 text-red-400 border border-red-600/20 hover:bg-red-600/20 hover:text-red-300 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
     fill="none" stroke="currentColor" stroke-width="2"
     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  <polyline points="3 6 5 6 21 6" />
  <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
  <path d="M10 11v6M14 11v6" />
  <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
</svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <tr>
                        <td colspan="8" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                            No anime found.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="mt-5">
        <?php echo e($anime->withQueryString()->links()); ?>

    </div>
<?php $__env->stopSection(); ?>


<?php echo $__env->make('layouts.admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\xampp8.5\htdocs\Animex\resources\views\admin\anime\index.blade.php ENDPATH**/ ?>