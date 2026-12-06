<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\SettingModel;

class Settings extends BaseController
{
    /** Whitelisted, editable settings (§40 — never trust arbitrary keys). */
    private array $fields = [
        'store_name', 'store_tagline', 'store_email', 'store_phone', 'whatsapp_number',
        'store_address', 'free_shipping_over', 'flat_shipping',
        'social_instagram', 'social_facebook', 'social_pinterest', 'social_youtube',
        'seo_title', 'seo_description',
        'hero_headline', 'hero_subtext', 'hero_cta_primary', 'hero_cta_secondary',
        'razorpay_key_id', 'razorpay_key_secret',
        'order_notify_email',
    ];

    public function index(): string
    {
        return view('admin/settings', [
            'title'  => 'Settings',
            'fields' => $this->fields,
        ]);
    }

    public function save()
    {
        // Who gets the "new order" email: one or more addresses, comma-separated.
        $notify = preg_split('/[\s,;]+/', (string) $this->request->getPost('order_notify_email'), -1, PREG_SPLIT_NO_EMPTY);
        $bad    = array_filter($notify, static fn ($a) => ! filter_var($a, FILTER_VALIDATE_EMAIL));
        if ($bad) {
            return redirect()->back()->withInput()->with('error', 'Not a valid email address for order notifications: ' . implode(', ', $bad) . '. Nothing was saved.');
        }

        $model = new SettingModel();
        foreach ($this->fields as $key) {
            $val = $key === 'order_notify_email' ? implode(', ', array_unique($notify)) : $this->request->getPost($key);
            if ($val !== null) {
                // F-010: Protect secret from accidental blanking
                if ($key === 'razorpay_key_secret' && trim((string) $val) === '') {
                    continue;
                }
                $model->put($key, (string) $val);
            }
        }
        cache()->delete('settings_map');

        return redirect()->to(site_url('admin/settings'))->with('success', 'Settings saved.');
    }
}
