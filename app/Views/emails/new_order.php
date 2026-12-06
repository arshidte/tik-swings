<?php
/**
 * "New order" email to the store team (OrderMailer::newOrder). Inline styles
 * and tables only: email apps ignore stylesheets.
 *
 * @var array $order
 * @var array $items
 * @var array $ship  decoded shipping address
 */
$muted = 'color:#7a6f66;';
$cell  = 'padding:8px 0;border-bottom:1px solid #eee4da;vertical-align:top;';
$paid  = $order['payment_status'] === 'paid';
?>
<!DOCTYPE html>
<html>
<body style="margin:0;padding:24px;background:#f6f1ea;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#2b241f;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:8px;">
    <tr><td style="padding:24px 24px 8px;">
        <p style="margin:0;<?= $muted ?>font-size:12px;text-transform:uppercase;letter-spacing:1px;"><?= esc(store_name()) ?> · New order</p>
        <h1 style="margin:6px 0 4px;font-size:22px;"><?= esc($order['order_number']) ?> · <?= price($order['total']) ?></h1>
        <p style="margin:0;<?= $muted ?>">
            <?= esc(date('j M Y, g:i A', strtotime($order['created_at']))) ?> ·
            <?= esc(payment_method_label($order['payment_method'])) ?> ·
            <strong style="color:<?= $paid ? '#2e7d4f' : '#a05a1c' ?>;"><?= $paid ? 'Paid' : 'Payment on delivery' ?></strong>
        </p>
    </td></tr>

    <tr><td style="padding:16px 24px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <tr>
                <td width="50%" style="vertical-align:top;padding-right:12px;">
                    <p style="margin:0 0 4px;<?= $muted ?>font-size:12px;">CUSTOMER</p>
                    <p style="margin:0;line-height:1.5;">
                        <strong><?= esc($ship['full_name'] ?? '') ?></strong><br>
                        <?= esc($order['phone']) ?><br>
                        <?= esc($order['email']) ?><br>
                        <span style="<?= $muted ?>"><?= empty($order['user_id']) ? 'Guest checkout' : 'Has an account' ?></span>
                    </p>
                </td>
                <td width="50%" style="vertical-align:top;">
                    <p style="margin:0 0 4px;<?= $muted ?>font-size:12px;">SHIP TO</p>
                    <p style="margin:0;line-height:1.5;">
                        <?= esc($ship['line1'] ?? '') ?><?php if (! empty($ship['line2'])): ?>, <?= esc($ship['line2']) ?><?php endif ?><br>
                        <?= esc($ship['city'] ?? '') ?>, <?= esc($ship['state'] ?? '') ?> <?= esc($ship['pincode'] ?? '') ?>
                        <?php if (! empty($ship['phone']) && $ship['phone'] !== $order['phone']): ?><br><?= esc($ship['phone']) ?><?php endif ?>
                    </p>
                </td>
            </tr>
        </table>
    </td></tr>

    <tr><td style="padding:20px 24px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <?php foreach ($items as $it): ?>
                <tr>
                    <td style="<?= $cell ?>">
                        <?= esc($it['product_name']) ?>
                        <?php if (! empty($it['variant_name'])): ?><br><span style="<?= $muted ?>font-size:12px;"><?= esc($it['variant_name']) ?></span><?php endif ?>
                        <?php if (! empty($it['sku'])): ?><br><span style="<?= $muted ?>font-size:12px;">SKU <?= esc($it['sku']) ?></span><?php endif ?>
                    </td>
                    <td style="<?= $cell ?>text-align:center;white-space:nowrap;padding:8px 12px;">× <?= (int) $it['quantity'] ?></td>
                    <td style="<?= $cell ?>text-align:right;white-space:nowrap;"><?= price($it['line_total']) ?></td>
                </tr>
            <?php endforeach ?>
        </table>
    </td></tr>

    <tr><td style="padding:12px 24px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="line-height:1.8;">
            <tr><td style="<?= $muted ?>">Subtotal</td><td align="right"><?= price($order['subtotal']) ?></td></tr>
            <?php if ((float) $order['discount'] > 0): ?>
                <tr><td style="<?= $muted ?>">Discount<?= $order['coupon_code'] ? ' (' . esc($order['coupon_code']) . ')' : '' ?></td><td align="right">−<?= price($order['discount']) ?></td></tr>
            <?php endif ?>
            <tr><td style="<?= $muted ?>">Shipping</td><td align="right"><?= (float) $order['shipping'] > 0 ? price($order['shipping']) : 'Free' ?></td></tr>
            <tr><td style="font-weight:bold;font-size:16px;">Total</td><td align="right" style="font-weight:bold;font-size:16px;"><?= price($order['total']) ?></td></tr>
        </table>
    </td></tr>

    <?php if (! empty($order['notes'])): ?>
        <tr><td style="padding:16px 24px 0;">
            <p style="margin:0 0 4px;<?= $muted ?>font-size:12px;">CUSTOMER NOTE</p>
            <p style="margin:0;padding:10px 12px;background:#f6f1ea;border-radius:6px;"><?= nl2br(esc($order['notes'])) ?></p>
        </td></tr>
    <?php endif ?>

    <tr><td style="padding:24px;">
        <a href="<?= esc(site_url('admin/orders/' . $order['id']), 'attr') ?>" style="display:inline-block;background:#2b241f;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:bold;">Open order in admin</a>
        <p style="margin:16px 0 0;<?= $muted ?>font-size:12px;">Reply to this email to write to the customer.</p>
    </td></tr>
</table>
</body>
</html>
