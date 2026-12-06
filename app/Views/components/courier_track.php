<?php
/**
 * "Track with courier" for a shipment.
 *
 * APS Cargo opens the parcel's result page directly (its tracking page takes
 * the waybill number as a form post). A1 Parcel's page only looks a parcel up
 * from numbers typed into it, so the LR number (and, where it may be shown,
 * the mobile it needs) are given with copy buttons beside a link to it.
 *
 * @var array  $shipment   carrier, tracking_number, mobile
 * @var bool   $showMobile whether the courier mobile may be shown (owner only, never on the public page)
 * @var string $label      button text
 */
$showMobile ??= false;
$label      ??= 'Track with courier';
$number     = (string) $shipment['tracking_number'];
?>
<?php if ($shipment['carrier'] === 'apscargo'): ?>
    <form method="post" action="https://www.apscargo.com/track-details.php" target="_blank" rel="noopener">
        <input type="hidden" name="track-bill" value="byWayBill">
        <input type="hidden" name="track-trackingNumber" value="<?= esc($number, 'attr') ?>">
        <button type="submit" class="btn-outline btn-block"><?= esc($label) ?></button>
    </form>
<?php elseif ($shipment['carrier'] === 'a1parcel'): ?>
    <div class="rounded-md bg-sand/60 p-3 mb-3 text-sm space-y-2">
        <p class="text-muted">A1 Parcel asks for these on its tracking page:</p>
        <p class="flex items-center justify-between gap-2"><span>LR number <span class="font-medium tabular-nums"><?= esc($number) ?></span></span>
            <button type="button" class="text-wood hover:text-wood-dark text-xs font-medium" data-copy="<?= esc($number, 'attr') ?>">Copy</button></p>
        <?php if ($showMobile && ! empty($shipment['mobile'])): ?>
            <p class="flex items-center justify-between gap-2"><span>Mobile <span class="font-medium tabular-nums"><?= esc($shipment['mobile']) ?></span></span>
                <button type="button" class="text-wood hover:text-wood-dark text-xs font-medium" data-copy="<?= esc($shipment['mobile'], 'attr') ?>">Copy</button></p>
        <?php else: ?>
            <p class="text-muted">Mobile: the number you gave at checkout.</p>
        <?php endif ?>
    </div>
    <a href="<?= esc(courier_tracking_url($shipment['carrier']), 'attr') ?>" target="_blank" rel="noopener" class="btn-outline btn-block"><?= esc($label) ?></a>
<?php else: ?>
    <a href="<?= esc(courier_tracking_url($shipment['carrier']), 'attr') ?>" target="_blank" rel="noopener" class="btn-outline btn-block"><?= esc($label) ?></a>
<?php endif ?>
