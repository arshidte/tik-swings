<?php

namespace App\Services;

use App\Models\OrderItemModel;

/**
 * Emails the store team about orders. The recipients come from the
 * "Order Notify Email" setting (Admin → Settings → Notifications); several
 * addresses can be given, separated by commas.
 *
 * Never throws: a mail failure is logged and must never break checkout.
 */
class OrderMailer
{
    /**
     * newOrder(), but after the response has gone to the customer: sending
     * over SMTP can take several seconds, and the customer shouldn't wait on
     * it after paying. Where the server can't end the response early (e.g.
     * the local dev server) it still sends, just at the end of the request.
     */
    public function newOrderAfterResponse(int $orderId): void
    {
        register_shutdown_function(function () use ($orderId): void {
            // Release the session first, or the customer's next page waits on its lock.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            ignore_user_abort(true);

            $order = (new \App\Models\OrderModel())->find($orderId);
            if ($order) {
                $this->newOrder($order);
            }
        });
    }

    /**
     * "New order" email to the store team, sent once an order is confirmed
     * (online payment received, or a cash-on-delivery order placed).
     */
    public function newOrder(array $order): bool
    {
        $to = self::recipients();
        if (! $to) {
            log_message('info', 'New-order email for {n} skipped: no order notification email is set.', ['n' => $order['order_number'] ?? '?']);

            return false;
        }

        try {
            helper(['format', 'store']);
            $items = (new OrderItemModel())->forOrder((int) $order['id']);
            $ship  = json_decode((string) ($order['shipping_address'] ?? ''), true) ?: [];

            $email = \Config\Services::email(null, false);
            $email->setMailType('html');
            $email->setTo($to);
            if (filter_var($order['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                $email->setReplyTo($order['email'], $ship['full_name'] ?? '');
            }
            $email->setSubject('New order ' . $order['order_number'] . ' · ' . price($order['total'])
                . ' · ' . ($ship['full_name'] ?? $order['email']));
            $email->setMessage(view('emails/new_order', ['order' => $order, 'items' => $items, 'ship' => $ship]));

            if (! @$email->send(false)) {
                log_message('error', 'New-order email for {n} could not be sent: {d}', [
                    'n' => $order['order_number'],
                    'd' => trim(strip_tags($email->printDebugger(['headers']))),
                ]);

                return false;
            }
            log_message('info', 'New-order email for {n} sent to {to}.', ['n' => $order['order_number'], 'to' => implode(', ', $to)]);

            return true;
        } catch (\Throwable $e) {
            log_message('error', 'New-order email for {n} failed: {m}', ['n' => $order['order_number'] ?? '?', 'm' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Valid addresses from the setting, e.g. "a@x.com, b@y.com".
     *
     * @return list<string>
     */
    public static function recipients(): array
    {
        $list = preg_split('/[\s,;]+/', (string) setting('order_notify_email', ''), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($list, static fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL))));
    }
}
