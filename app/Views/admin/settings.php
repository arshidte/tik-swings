<?= $this->extend('admin/layout') ?>

<?= $this->section('content') ?>
<?php
$groups = [
    'Store' => ['store_name', 'store_tagline', 'store_email', 'store_phone', 'whatsapp_number', 'store_address'],
    'Shipping' => ['free_shipping_over', 'flat_shipping'],
    'Homepage hero' => ['hero_headline', 'hero_subtext', 'hero_cta_primary', 'hero_cta_secondary'],
    'SEO defaults' => ['seo_title', 'seo_description'],
    'Social links' => ['social_instagram', 'social_facebook', 'social_pinterest', 'social_youtube'],
    'Payments (Razorpay)' => ['razorpay_key_id', 'razorpay_key_secret'],
    'Notifications' => ['order_notify_email'],
];
$multiline = ['store_address', 'hero_subtext', 'seo_description'];
$help = [
    'order_notify_email' => 'Gets an email for every confirmed order (paid online, or cash on delivery). Separate several addresses with commas; leave empty to turn it off.',
];
?>
<form method="post" action="<?= base_url('admin/settings/save') ?>" class="max-w-3xl space-y-6">
    <?= csrf_field() ?>
    <?php foreach ($groups as $group => $keys): ?>
        <div class="bg-surface rounded-lg border border-line p-5">
            <h2 class="font-medium mb-4"><?= esc($group) ?></h2>
            <div class="grid sm:grid-cols-2 gap-4">
                <?php foreach ($keys as $key):
                    $label = ucwords(str_replace('_', ' ', $key));
                    $span  = in_array($key, $multiline, true) ? 'sm:col-span-2' : '';
                    $type  = str_contains($key, 'secret') ? 'password' : 'text'; ?>
                    <div class="<?= $span ?>">
                        <label class="field-label" for="<?= $key ?>"><?= esc($label) ?></label>
                        <?php if (in_array($key, $multiline, true)): ?>
                            <textarea id="<?= $key ?>" name="<?= $key ?>" rows="<?= $key === 'instagram_reels' ? 5 : 2 ?>" class="field-input"><?= esc(setting($key)) ?></textarea>
                        <?php elseif ($key === 'razorpay_key_secret'): ?>
                            <?php $isConfigured = setting('razorpay_key_secret') || env('RAZORPAY_KEY_SECRET') || getenv('RAZORPAY_KEY_SECRET'); ?>
                            <input id="<?= $key ?>" name="<?= $key ?>" type="password" class="field-input" value="" placeholder="<?= $isConfigured ? '•••••••••••• (leave blank to keep current secret)' : 'Enter key secret (or set in .env)' ?>">
                            <p class="field-help text-xs text-muted mt-1">Recommended: define <code>RAZORPAY_KEY_SECRET</code> in your server <code>.env</code> file.</p>
                        <?php else: ?>
                            <input id="<?= $key ?>" name="<?= $key ?>" type="<?= $type ?>" class="field-input" value="<?= esc(setting($key)) ?>">
                        <?php endif ?>
                        <?php if (! empty($help[$key])): ?><p class="field-help"><?= esc($help[$key]) ?></p><?php endif ?>
                    </div>
                <?php endforeach ?>
            </div>
        </div>
    <?php endforeach ?>
    <button class="btn-primary">Save settings</button>
</form>
<?= $this->endSection() ?>
