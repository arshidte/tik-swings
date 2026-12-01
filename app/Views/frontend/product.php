<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$p        = $product;
$images   = $p['images'] ?: [['image' => null, 'alt_text' => $p['name']]];
$inWish   = in_array((int) $p['id'], array_map('intval', $wishIds), true);
$inStock  = $p['stock_status'] !== 'out_of_stock' && ((int) $p['stock'] > 0 || $p['stock_status'] === 'made_to_order' || ! empty($p['variants']));

// Group variant attributes into selectable option groups.
$optionBadges = $optionBadges ?? [];   // attribute_value_id => badge text (per product)
$optionGroups = [];
foreach ($p['variants'] as $v) {
    foreach ($v['attributes'] ?? [] as $a) {
        $optionGroups[$a['attribute']]['slug'] = $a['attribute_slug'];
        $optionGroups[$a['attribute']]['values'][$a['value']] = [
            'id' => $a['attribute_value_id'] ?? null, 'value' => $a['value'], 'swatch' => $a['swatch'] ?? null,
            'badge' => $optionBadges[(int) ($a['attribute_value_id'] ?? 0)] ?? null,
        ];
    }
}
$defaultVariant = null;
foreach ($p['variants'] as $v) {
    if (! empty($v['is_default'])) { $defaultVariant = $v; break; }
}
$defaultVariant = $defaultVariant ?: ($p['variants'][0] ?? null);
// The page opens on the default variant, so its price and "was" price must pair up.
$shownCompare = $defaultVariant ? $defaultVariant['compare_price'] : $p['compare_price'];
$discount     = discount_percent($defaultVariant['price'] ?? $p['price'], $shownCompare ?? 0);

$accordions = array_filter([
    'Description'      => $p['description'],
    'Dimensions'      => $p['dimensions'] ? "Overall size: {$p['dimensions']}. Weight capacity: {$p['weight_capacity']}." : null,
    'Materials'       => $p['material'] ? implode(' · ', array_filter([$p['material'], $p['wood_type'] ?: null, $p['finish'] ? "{$p['finish']} finish" : null])) . '.' : null,
    'Craftsmanship'   => $p['craftsmanship'] ?: null,
    'Installation'    => $p['installation_available'] ? 'Expert installation available across most Indian cities. Recommended for ceiling-mounted swings.' : null,
    'Delivery'        => $p['delivery_estimate'] ? "{$p['delivery_estimate']}. We keep you updated at every step." : null,
    'Returns'         => $p['returns_policy'] ?: null,
    'Warranty'        => $p['warranty'] ?: null,
    'Care Instructions' => $p['care_instructions'] ?: null,
]);
// Sections an admin can write as rich text; everything else is plain text with nl2br.
$richAccordions = ['Description', 'Craftsmanship', 'Returns', 'Care Instructions'];
?>

<div class="container-page py-4 sm:py-5"
     data-product-root data-product-id="<?= (int) $p['id'] ?>"
     data-has-variants="<?= ! empty($p['variants']) ? '1' : '0' ?>"
     data-default-variant="<?= (int) ($defaultVariant['id'] ?? 0) ?>"
     data-base-price="<?= esc((string) ($defaultVariant['price'] ?? $p['price']), 'attr') ?>">

    <!-- Breadcrumbs -->
    <nav aria-label="Breadcrumb" class="text-sm text-muted mb-3 sm:mb-4">
        <ol class="flex items-center gap-2 flex-wrap">
            <li><a href="<?= base_url('/') ?>" class="hover:text-wood">Home</a></li>
            <li aria-hidden="true">/</li>
            <li><a href="<?= base_url('shop') ?>" class="hover:text-wood">Shop</a></li>
            <?php if (! empty($p['category'])): ?>
                <li aria-hidden="true">/</li>
                <li><a href="<?= base_url('category/' . $p['category']['slug']) ?>" class="hover:text-wood"><?= esc($p['category']['name']) ?></a></li>
            <?php endif ?>
        </ol>
    </nav>

    <div class="lg:grid lg:grid-cols-2 lg:gap-12 xl:gap-16">
        <!-- ===================== GALLERY (§24) ===================== -->
        <div class="lg:sticky lg:top-[calc(var(--header-height)+1.5rem)] lg:self-start">
            <div class="flex flex-col-reverse sm:flex-row-reverse lg:flex-row-reverse gap-3">
                <!-- Main image -->
                <div class="flex-1 min-w-0 relative">
                    <div class="relative rounded-lg overflow-hidden bg-sand" data-gallery-main>
                        <!-- Swipeable track: native scroll-snap, one slide per image -->
                        <div class="flex items-center overflow-x-auto snap-x snap-mandatory no-scrollbar overscroll-x-contain" data-gallery-track
                             aria-roledescription="carousel" aria-label="Product images">
                            <?php foreach ($images as $i => $img): ?>
                                <div class="w-full shrink-0 snap-center snap-always" data-gallery-slide
                                     role="group" aria-roledescription="slide" aria-label="<?= $i + 1 ?> of <?= count($images) ?>">
                                    <img src="<?= esc(product_image($img['image']), 'attr') ?>" alt="<?= esc($img['alt_text'] ?: $p['name'], 'attr') ?>"
                                         <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> draggable="false"
                                         class="w-full h-auto block cursor-zoom-in select-none" data-gallery-image>
                                </div>
                            <?php endforeach ?>
                        </div>
                        <?php if ($discount > 0): ?><span class="badge-sale absolute top-4 left-4">-<?= $discount ?>%</span><?php endif ?>
                        <button type="button" class="absolute bottom-4 right-4 w-10 h-10 rounded-full bg-bg/90 backdrop-blur flex items-center justify-center shadow-soft hover:bg-white" data-gallery-zoom aria-label="View full screen">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>
                        </button>
                    </div>
                    <!-- Dots (mobile/tablet; desktop uses the thumbnails) -->
                    <?php if (count($images) > 1): ?>
                    <div class="lg:hidden flex justify-center items-center gap-2 mt-3" data-gallery-dots>
                        <?php foreach ($images as $i => $img): ?>
                            <button type="button" class="h-2 rounded-full transition-all duration-300 <?= $i === 0 ? 'w-5 bg-wood' : 'w-2 bg-line' ?>"
                                    data-gallery-dot="<?= $i ?>" aria-label="Show image <?= $i + 1 ?>" aria-current="<?= $i === 0 ? 'true' : 'false' ?>"></button>
                        <?php endforeach ?>
                    </div>
                    <?php endif ?>
                </div>
                <!-- Thumbnails (desktop only) -->
                <?php if (count($images) > 1): ?>
                <div class="hidden lg:flex lg:flex-col gap-3 overflow-auto no-scrollbar" role="tablist" aria-label="Product images">
                    <?php foreach ($images as $i => $img): ?>
                        <button type="button" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"
                                class="shrink-0 w-16 h-16 sm:w-20 sm:h-20 rounded-md overflow-hidden bg-sand ring-2 transition <?= $i === 0 ? 'ring-wood' : 'ring-transparent hover:ring-line' ?>"
                                data-gallery-thumb="<?= $i ?>" data-image="<?= esc(product_image($img['image']), 'attr') ?>" data-alt="<?= esc($img['alt_text'] ?: $p['name'], 'attr') ?>">
                            <img src="<?= esc(product_image($img['image']), 'attr') ?>" alt="" width="80" height="80" loading="lazy" class="w-full h-full object-cover">
                        </button>
                    <?php endforeach ?>
                </div>
                <?php endif ?>
            </div>
        </div>

        <!-- ===================== INFO (§23) ===================== -->
        <div class="mt-6 lg:mt-0">
            <?php if (! empty($p['wood_type'])): ?><p class="eyebrow"><?= esc($p['wood_type']) ?> · <?= esc($p['finish']) ?> finish</p><?php endif ?>
            <h1 class="mt-1.5 font-display leading-tight text-[1.625rem] sm:text-3xl lg:text-[2rem]"><?= esc($p['name']) ?></h1>

            <?php if ((int) $p['rating_count'] > 0): ?>
                <div class="flex items-center gap-2 mt-2">
                    <?= star_row((float) $p['rating_avg']) ?>
                    <a href="#reviews" class="text-sm text-muted hover:text-wood"><?= number_format($p['rating_avg'], 1) ?> · <?= (int) $p['rating_count'] ?> reviews</a>
                </div>
            <?php endif ?>

            <!-- Price -->
            <div class="flex items-baseline gap-3 mt-3">
                <span class="text-2xl font-display tabular-nums" data-price><?= price($defaultVariant['price'] ?? $p['price']) ?></span>
                <?php if ($discount > 0): ?>
                    <span class="text-lg text-subtle line-through tabular-nums" data-compare-price><?= price($shownCompare) ?></span>
                    <span class="badge-sale" data-discount-badge>-<?= $discount ?>%</span>
                <?php endif ?>
            </div>
            <p class="text-xs text-muted mt-1">Inclusive of all taxes · <span data-sku>SKU: <?= esc($defaultVariant['sku'] ?? $p['sku']) ?></span></p>

            <?php if (! empty($p['short_description'])): ?>
                <p class="mt-3 text-muted leading-relaxed max-w-prose line-clamp-2" title="<?= esc($p['short_description'], 'attr') ?>"><?= esc($p['short_description']) ?></p>
            <?php endif ?>

            <!-- Variant options (§15) -->
            <?php if (! empty($optionGroups)): ?>
                <div class="mt-4 space-y-3" data-variant-options>
                    <?php foreach ($optionGroups as $groupName => $group): ?>
                        <div data-option-group data-attribute="<?= esc($group['slug'], 'attr') ?>">
                            <p class="text-xs font-medium mb-1.5"><?= esc($groupName) ?>: <span class="text-muted" data-option-selected></span></p>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ($group['values'] as $val): ?>
                                    <button type="button" class="relative min-h-[40px] lg:min-h-[36px] px-4 rounded-md border border-line text-sm hover:border-ink transition data-[selected=true]:border-ink data-[selected=true]:bg-ink data-[selected=true]:text-bg"
                                            data-option-value data-value-id="<?= (int) $val['id'] ?>" data-value-label="<?= esc($val['value'], 'attr') ?>">
                                        <?php if (! empty($val['swatch'])): ?><span class="inline-block w-3.5 h-3.5 rounded-full mr-1.5 align-middle border border-black/10" style="background:<?= esc($val['swatch'], 'attr') ?>"></span><?php endif ?>
                                        <?= esc($val['value']) ?>
                                        <?php if (! empty($val['badge'])): ?><span class="absolute -top-2 -right-2 rounded-full bg-terracotta text-bg text-[10px] leading-none font-medium px-1.5 py-0.5 whitespace-nowrap shadow-sm pointer-events-none"><?= esc($val['badge']) ?></span><?php endif ?>
                                    </button>
                                <?php endforeach ?>
                            </div>
                            <?php if (strtolower($groupName) === 'size'): ?>
                                <details class="mt-2 group rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-900">
                                    <summary class="flex items-center gap-2 px-3 py-2 cursor-pointer select-none font-medium text-amber-800 list-none [&::-webkit-details-marker]:hidden">
                                        <svg class="w-4 h-4 shrink-0 text-amber-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 8v4m0 4h.01"/></svg>
                                        How to choose the right size?
                                        <svg class="w-4 h-4 ml-auto transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="m6 9 6 6 6-6"/></svg>
                                    </summary>
                                    <div class="px-3 pb-3 leading-relaxed">
                                        <p>Measure the available space (Wall to Wall or Wall to Pillar). A minimum gap of <strong>15 cm on each side</strong> is required for safe swinging.</p>
                                        <p class="mt-1 text-amber-700">Example: If your space is <strong>150 cm</strong>, the ideal swing size is <strong>150 − (15×2) = 120 cm</strong>.</p>
                                    </div>
                                </details>
                            <?php endif ?>
                        </div>
                    <?php endforeach ?>
                </div>
            <?php endif ?>

            <!-- Add-ons: "Complete your swing" (admin-mapped, optional, each with its own variants) -->
            <?php if (! empty($addons) && $inStock): ?>
                <section class="mt-4 rounded-lg border border-line overflow-hidden" data-addons aria-labelledby="addons-heading">
                    <div class="px-4 pt-2.5 pb-1 flex items-baseline justify-between gap-3">
                        <h2 id="addons-heading" class="text-sm font-medium">Complete your swing <span class="font-normal text-xs text-muted">· optional, added with the swing</span></h2>
                        <p class="text-xs text-muted whitespace-nowrap" data-addon-summary><span data-addon-summary-label>Swing only</span> <span class="text-sm font-medium text-ink tabular-nums" data-addon-total></span></p>
                    </div>
                    <ul class="divide-y divide-line">
                        <?php foreach ($addons as $a):
                            $aid       = (int) $a['product_id'];
                            $defValues = [];
                            foreach ($a['variants'] as $av) {
                                if ($av['id'] === $a['variant_id']) { $defValues = $av['values']; break; }
                            }
                        ?>
                            <li class="px-4 py-3 transition-colors has-[[data-addon-check]:checked]:bg-sand/40" data-addon
                                data-product-id="<?= $aid ?>" data-variant-id="<?= (int) $a['variant_id'] ?>" data-price="<?= esc((string) $a['price'], 'attr') ?>">
                                <div class="flex gap-3 items-start">
                                    <input type="checkbox" id="addon-<?= $aid ?>" class="mt-2.5 w-5 h-5 shrink-0 rounded border-line text-wood focus:ring-wood/30 cursor-pointer"
                                           data-addon-check <?= $a['is_preselected'] ? 'checked' : '' ?>>
                                    <label for="addon-<?= $aid ?>" class="shrink-0 cursor-pointer">
                                        <img src="<?= esc($a['image'], 'attr') ?>" alt="" width="48" height="48" loading="lazy" class="w-12 h-12 rounded-md object-cover bg-sand" data-addon-image>
                                    </label>
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-start justify-between gap-3">
                                            <span class="text-sm leading-snug"><label for="addon-<?= $aid ?>" class="font-medium cursor-pointer"><?= esc($a['name']) ?></label>
                                                <a href="<?= esc($a['url'], 'attr') ?>" target="_blank" rel="noopener" class="ml-1.5 text-xs text-muted hover:text-wood hover:underline underline-offset-2 whitespace-nowrap">View details</a></span>
                                            <span class="text-sm tabular-nums whitespace-nowrap" data-addon-price>+<?= price($a['price']) ?></span>
                                        </div>

                                        <?php foreach ($a['groups'] as $g): ?>
                                            <div class="mt-1.5" data-addon-group data-attribute="<?= esc($g['slug'], 'attr') ?>">
                                                <p class="text-xs text-muted mb-1"><?= esc($g['name']) ?>: <span class="text-ink" data-addon-selected></span></p>
                                                <div class="flex flex-wrap gap-1.5">
                                                    <?php foreach ($g['values'] as $gv): $sel = in_array($gv['id'], $defValues, true); ?>
                                                        <button type="button"
                                                                class="min-h-[32px] px-3 rounded-md border border-line text-xs hover:border-ink transition disabled:opacity-40 disabled:line-through disabled:cursor-not-allowed data-[selected=true]:border-ink data-[selected=true]:bg-ink data-[selected=true]:text-bg"
                                                                data-addon-value data-value-id="<?= (int) $gv['id'] ?>" data-value-label="<?= esc($gv['label'], 'attr') ?>"
                                                                data-selected="<?= $sel ? 'true' : 'false' ?>" aria-pressed="<?= $sel ? 'true' : 'false' ?>">
                                                            <?php if (! empty($gv['swatch'])): ?><span class="inline-block w-3 h-3 rounded-full mr-1 align-middle border border-black/10" style="background:<?= esc($gv['swatch'], 'attr') ?>"></span><?php endif ?>
                                                            <?= esc($gv['label']) ?>
                                                        </button>
                                                    <?php endforeach ?>
                                                </div>
                                            </div>
                                        <?php endforeach ?>
                                    </div>
                                </div>
                                <?php if (! empty($a['variants'])): ?>
                                    <script type="application/json" data-addon-variants><?= json_encode($a['variants'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
                                <?php endif ?>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>

            <!-- Quantity + CTAs -->
            <div class="mt-4 flex items-stretch gap-3">
                <div class="inline-flex items-center border border-line rounded-md" data-qty-selector>
                    <button type="button" class="w-11 h-12 flex items-center justify-center text-muted hover:text-ink text-lg" data-qty-dec aria-label="Decrease quantity">–</button>
                    <input type="text" inputmode="numeric" value="1" class="w-10 text-center bg-transparent font-medium tabular-nums focus:outline-none" data-qty-input aria-label="Quantity" readonly>
                    <button type="button" class="w-11 h-12 flex items-center justify-center text-muted hover:text-ink text-lg" data-qty-inc aria-label="Increase quantity">+</button>
                </div>
                <button type="button" class="btn-primary flex-1" data-pdp-add <?= $inStock ? '' : 'disabled' ?>>
                    <span data-btn-label><?= $inStock ? 'Add to Cart' : 'Currently Unavailable' ?></span>
                </button>
                <button type="button" class="w-12 h-12 shrink-0 rounded-md border border-line flex items-center justify-center hover:border-ink transition <?= $inWish ? 'text-terracotta' : 'text-ink' ?>"
                        data-wishlist-toggle="<?= (int) $p['id'] ?>" aria-pressed="<?= $inWish ? 'true' : 'false' ?>" aria-label="Add to wishlist">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="<?= $inWish ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="1.6" data-heart><path stroke-linecap="round" stroke-linejoin="round" d="M12 20s-7-4.4-7-9.3C5 7.9 7 6 9.3 6c1.4 0 2.7.7 3.4 1.9C13.4 6.7 14.7 6 16.1 6 18.4 6 20 7.9 20 10.7 20 15.6 12 20 12 20Z"/></svg>
                </button>
            </div>
            <button type="button" class="btn-wood btn-block mt-2.5" data-pdp-buy <?= $inStock ? '' : 'disabled' ?>>Buy Now</button>

            <!-- Assurance strip -->
            <ul class="mt-5 grid grid-cols-2 gap-y-3 gap-x-4 text-sm border-t border-line pt-6">
                <?php
                $assur = array_filter([
                    [
                        '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
                        $p['delivery_estimate'] ?: 'Handcrafted to order'
                    ],
                    $p['warranty'] ? [
                        '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
                        $p['warranty']
                    ] : null,
                    [
                        '<path d="m17 14 3 3.3a1 1 0 0 1-.7 1.7H4.7a1 1 0 0 1-.7-1.7L7 14h-.3a1 1 0 0 1-.7-1.7L9 9h-.2A1 1 0 0 1 8 7.3L12 3l4 4.3a1 1 0 0 1-.8 1.7H15l3 3.3a1 1 0 0 1-.8 1.7H17Z"/><path d="M12 22v-3"/>', 
                        $p['material'] ?: 'Solid wood'
                    ],
                    [
                        '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>', 
                        $p['installation_available'] ? 'Installation available' : 'Easy self-assembly'
                    ],
                ]);
                foreach ($assur as [$svg_inner, $label]): ?>
                    <li class="flex items-center gap-2 text-muted">
                        <svg class="w-5 h-5 text-wood shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                            <?= $svg_inner ?>
                        </svg>
                        <span><?= esc($label) ?></span>
                    </li>
                <?php endforeach ?>
            </ul>

            <!-- Accordions (§25) -->
            <div class="mt-6 divide-y divide-line border-t border-line" data-accordions>
                <?php foreach ($accordions as $heading => $body):
                    if (empty(trim(strip_tags((string) $body)))) continue;
                    $id = url_title($heading, '-', true); ?>
                    <div>
                        <h3>
                            <button type="button" class="w-full flex items-center justify-between py-4 text-left font-medium"
                                    aria-expanded="false" aria-controls="acc-<?= $id ?>" data-accordion-trigger>
                                <?= esc($heading) ?>
                                <svg class="w-5 h-5 text-muted transition-transform duration-300" data-accordion-icon fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" d="m6 9 6 6 6-6"/></svg>
                            </button>
                        </h3>
                        <div id="acc-<?= $id ?>" class="grid grid-rows-[0fr] transition-all duration-300 ease-out-soft" data-accordion-panel>
                            <div class="overflow-hidden">
                                <div class="pb-5 text-muted leading-relaxed max-w-prose <?= in_array($heading, $richAccordions, true) ? 'product-description' : '' ?>"><?= in_array($heading, $richAccordions, true) ? cms_html($body) : nl2br(esc($body)) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach ?>
            </div>
        </div>
    </div>

    <!-- ============== CUSTOMER GALLERY (user-uploaded media) ============== -->
    <?php if (! empty($product['user_media'])):
        $galleryAll   = $product['user_media'];
        $galleryTotal = count($galleryAll);
        $initialCount = 10;                       // lazy-load beyond 10 (§ requirement)
        $initial      = array_slice($galleryAll, 0, $initialCount);
        $hasMore      = $galleryTotal > $initialCount;
    ?>
        <section id="customer-gallery" class="mt-16 lg:mt-24 border-t border-line pt-12">
            <div class="flex items-end justify-between gap-4 mb-6">
                <div>
                    <p class="eyebrow">Shared by our community</p>
                    <h2 class="text-h2 font-display mt-2">From Our Customers' Homes</h2>
                    <p class="text-muted mt-2 max-w-prose">Real photos and videos from people who live with this swing every day.</p>
                </div>
            </div>
            <!-- Horizontal strip: ≥6 tiles visible on desktop, scroll for more, lazy-load past 10 -->
            <div class="flex gap-3 overflow-x-auto no-scrollbar snap-x snap-mandatory -mx-1 px-1 pb-2 scroll-smooth"
                 data-gallery-strip
                 data-product-id="<?= (int) $p['id'] ?>">
                <?= view('frontend/partials/gallery_tiles', ['items' => $initial, 'productName' => $p['name']]) ?>
                <?php if ($hasMore): ?>
                    <div class="shrink-0 w-28 sm:w-32 aspect-square flex items-center justify-center text-subtle"
                         data-gallery-sentinel data-offset="<?= $initialCount ?>" aria-hidden="true">
                        <svg class="w-6 h-6 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.4 0 0 5.4 0 12h4z"/></svg>
                    </div>
                <?php endif ?>
            </div>
        </section>
    <?php endif ?>

    <!-- ===================== REVIEWS (§17) ===================== -->
    <section id="reviews" class="mt-16 lg:mt-24 border-t border-line pt-12">
        <h2 class="text-h2 font-display mb-8">What Our Customers Say</h2>
        <?php if (! empty($reviews)): ?>
            <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6" data-reviews-grid>
                <?= view('frontend/partials/review_cards', ['reviews' => $reviews]) ?>
            </div>
            <?php if ($reviewTotal > count($reviews)): ?>
                <div class="mt-8 text-center">
                    <button type="button" class="btn-outline" data-reviews-more data-product-id="<?= (int) $p['id'] ?>"
                            data-offset="<?= count($reviews) ?>" data-total="<?= (int) $reviewTotal ?>">
                        Show more reviews <span class="text-muted" data-reviews-remaining>(<?= $reviewTotal - count($reviews) ?> more)</span>
                    </button>
                </div>
            <?php endif ?>
        <?php else: ?>
            <p class="text-muted">No reviews yet — be the first to share how this swing lives in your home.</p>
        <?php endif ?>
    </section>

    <!-- ===================== RELATED ===================== -->
    <?php if (! empty($related)): ?>
        <section class="mt-16 lg:mt-24">
            <h2 class="text-h2 font-display mb-8">You May Also Like</h2>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-x-4 gap-y-8 sm:gap-x-6">
                <?php foreach ($related as $rp): ?>
                    <?= view('components/product_card', ['product' => $rp, 'wishIds' => $wishIds]) ?>
                <?php endforeach ?>
            </div>
        </section>
    <?php endif ?>
</div>

<!-- ===================== STICKY BUY BAR (§26) =====================
     Appears whenever the main Add to Cart button is scrolled out of view, on every
     screen size, so the purchase action is never more than a glance away. It shows
     the live total (incl. ticked add-ons) and the currently selected options. -->
<div class="fixed inset-x-0 bottom-0 z-30 bg-surface/95 backdrop-blur border-t border-line shadow-[0_-6px_20px_rgb(0_0_0/0.06)] translate-y-full transition-transform duration-300 ease-out-soft" data-sticky-bar inert>
    <div class="container-page flex items-center gap-3 py-2.5 pb-safe">
        <div class="hidden md:flex items-center gap-3 min-w-0 flex-1">
            <img src="<?= esc(product_image($images[0]['image'] ?? null), 'attr') ?>" alt="" width="44" height="44" class="w-11 h-11 rounded-md object-cover bg-sand shrink-0" data-sticky-thumb>
            <div class="min-w-0">
                <p class="text-sm font-medium truncate"><?= esc($p['name']) ?></p>
                <p class="text-xs text-muted truncate" data-sticky-variant></p>
            </div>
        </div>
        <div class="shrink-0">
            <p class="font-display text-lg tabular-nums leading-none" data-sticky-price><?= price($defaultVariant['price'] ?? $p['price']) ?></p>
            <p class="hidden md:block text-[11px] text-muted mt-0.5" data-sticky-addon-note></p>
        </div>
        <button type="button" class="btn-primary flex-1 md:flex-none md:w-44 btn-sm" data-pdp-add <?= $inStock ? '' : 'disabled' ?>>Add to Cart</button>
        <button type="button" class="btn-wood flex-1 md:flex-none md:w-36 btn-sm" data-pdp-buy <?= $inStock ? '' : 'disabled' ?>>Buy Now</button>
    </div>
</div>

<!-- Fullscreen gallery (§24) -->
<div class="fixed inset-0 z-[60] bg-ink/95 hidden items-center justify-center" data-lightbox>
    <button type="button" class="absolute top-4 right-4 w-11 h-11 rounded-full bg-white/10 text-white flex items-center justify-center z-10" data-lightbox-close aria-label="Close">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
    </button>
    <figure class="flex flex-col items-center gap-3 max-w-[92vw] max-h-[90vh]">
        <img src="" alt="" class="max-w-[92vw] max-h-[82vh] object-contain" data-lightbox-image>
        <video controls playsinline class="max-w-[92vw] max-h-[82vh] object-contain hidden" data-lightbox-video></video>
        <figcaption class="text-bg/80 text-sm text-center hidden" data-lightbox-caption></figcaption>
    </figure>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script type="module" src="<?= base_url('assets/js/product.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/product.js') ?: 1 ?>"></script>
<?= $this->endSection() ?>
