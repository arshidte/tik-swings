<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Who gets the "new order" email (OrderMailer). Editable afterwards in
 * Admin → Settings → Notifications; an existing value is left alone.
 */
class AddOrderNotifyEmailSetting extends Migration
{
    private const KEY = 'order_notify_email';

    public function up(): void
    {
        if ($this->db->table('settings')->where('key', self::KEY)->countAllResults() === 0) {
            $now = date('Y-m-d H:i:s');
            $this->db->table('settings')->insert([
                'key'        => self::KEY,
                'value'      => 'theinteriorkampany@gmail.com',
                'group'      => 'notifications',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        cache()->delete('settings_map');
    }

    public function down(): void
    {
        $this->db->table('settings')->where('key', self::KEY)->delete();
        cache()->delete('settings_map');
    }
}
