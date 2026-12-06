<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Record the gateway refund for a payment, so a cancelled or refunded order
 * shows which refund returned the money and is never refunded twice.
 */
class AddRefundFieldsToPayments extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('payments', [
            'refund_ref'  => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true, 'after' => 'provider_order'],
            'refunded_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'refund_ref'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('payments', ['refund_ref', 'refunded_at']);
    }
}
