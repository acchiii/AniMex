<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames((['count' => 1]));

foreach ($attributes->all() as $__key => $__value) {
    if (in_array($__key, $__propNames)) {
        $$__key = $$__key ?? $__value;
    } else {
        $__newAttributes[$__key] = $__value;
    }
}

$attributes = new \Illuminate\View\ComponentAttributeBag($__newAttributes);

unset($__propNames);
unset($__newAttributes);

foreach (array_filter((['count' => 1]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars); ?>

<?php for($i = 0; $i < $count; $i++): ?>
    <div class="group relative animate-shimmer" 
         style="background: linear-gradient(to right, #e5e7eb 8%, #d1d5db 18%, #e5e7eb 33%); background-size: 1000px 100%;">
        <div class="relative aspect-[3/4] rounded-xl overflow-hidden 
                    bg-gray-200 dark:bg-gray-800 
                    shadow-sm dark:shadow-none 
                    ring-1 ring-gray-200/60 dark:ring-gray-700/40">
            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent 
                        opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        </div>
        <div class="mt-3 space-y-2">
            <div class="h-4 bg-gray-200 dark:bg-gray-800 rounded animate-pulse"></div>
            <div class="h-3 bg-gray-200 dark:bg-gray-800 rounded w-2/3 animate-pulse"></div>
        </div>
    </div>
<?php endfor; ?>
<?php /**PATH C:\xampp8.5\htdocs\Animex\resources\views\components\skeleton-card.blade.php ENDPATH**/ ?>