<?php

namespace App\Controllers\Checkout;

use App\Controllers\BaseController;
use App\Libraries\Payment\PaymentManager;
use App\Models\AddressModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\UserModel;
use App\Services\CartService;
use App\Services\OrderMailer;
use App\Services\OrderService;
use App\Services\SmsService;

class Checkout extends BaseController
{
    private function uid(): int
    {
        return (int) session()->get('user_id');
    }

    /** Current user id, or null for a guest checkout. */
    private function uidOrNull(): ?int
    {
        $id = $this->uid();

        return $id > 0 ? $id : null;
    }

    public function index()
    {
        $snapshot = (new CartService())->snapshot();
        if (empty($snapshot['items'])) {
            return redirect()->to(site_url('cart'))->with('info', 'Your cart is empty.');
        }

        $idempotencyKey = bin2hex(random_bytes(16));

        return view('checkout/index', [
            'meta'           => ['title' => 'Checkout — ' . store_name()],
            'snapshot'       => $snapshot,
            'addresses'      => (new AddressModel())->forUser($this->uid()),
            'user'           => (new UserModel())->find($this->uid()) ?: [],
            'methods'        => (new PaymentManager())->available(),
            'idempotencyKey' => $idempotencyKey,
            'bodyClass'      => 'bg-sand/30',
        ]);
    }

    public function place()
    {
        $rules = [
            'full_name' => 'required|max_length[120]',
            'phone'     => 'required|' . AddressModel::PHONE_RULE,
            'email'     => 'required|valid_email',
            'line1'     => 'required|max_length[190]',
            'city'      => 'required|max_length[80]',
            'state'     => 'required|max_length[80]',
            'pincode'   => AddressModel::PINCODE_RULE,
            'payment_method' => 'required',
        ];
        $post            = $this->request->getPost();
        $post['pincode'] = AddressModel::normalizePincode($post['pincode'] ?? '');
        $post['phone']   = AddressModel::normalizePhone($post['phone'] ?? '');
        $messages        = [
            'pincode' => ['regex_match' => AddressModel::PINCODE_MESSAGE],
            'phone'   => ['regex_match' => AddressModel::PHONE_MESSAGE],
        ];
        if (! $this->validateData($post, $rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $method = (new PaymentManager())->get($this->request->getPost('payment_method'));
        if (! $method) {
            return redirect()->back()->withInput()->with('error', 'Please choose a valid payment method.');
        }

        $shipping = [
            'full_name' => $this->request->getPost('full_name'),
            'phone'     => $post['phone'],
            'line1'     => $this->request->getPost('line1'),
            'line2'     => $this->request->getPost('line2'),
            'city'      => $this->request->getPost('city'),
            'state'     => $this->request->getPost('state'),
            'pincode'   => $post['pincode'],
            'country'   => 'India',
        ];
        $customer = ['email' => $this->request->getPost('email'), 'phone' => $shipping['phone']];

        // Optionally save the address to the account (logged-in users only).
        if ($this->uidOrNull() !== null && $this->request->getPost('save_address')) {
            (new AddressModel())->insert(['user_id' => $this->uid()] + $shipping);
        }

        $idempotencyKey = (string) $this->request->getPost('idempotency_key');

        try {
            $order = (new OrderService())->createFromCart(
                $this->uidOrNull(),
                $customer,
                $shipping,
                $method->key(),
                $this->request->getPost('notes'),
                $idempotencyKey ?: null
            );
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        // An idempotent retry returns the order created by the first submit; follow
        // that order's own payment method so an unpaid online order is never
        // confirmed as cash on delivery (e.g. Back button, then COD chosen).
        $method = (new PaymentManager())->get((string) $order['payment_method']) ?? $method;

        // A retry can return an order that was already paid, or one whose
        // unpaid hold expired and was cancelled; never reopen payment for those.
        if ($order['payment_status'] === 'paid') {
            $this->rememberOrder($order['order_number']);

            return redirect()->to(site_url('checkout/confirmation/' . $order['order_number']));
        }
        if ($order['status'] === 'cancelled') {
            return redirect()->to(site_url('checkout'))->with('error', 'That checkout expired after '
                . OrderService::UNPAID_HOLD_MINUTES . ' minutes without payment, so the items were released. Please place your order again.');
        }

        // Remember the order in this session so a guest can view its
        // confirmation and later claim it into a new account.
        $this->rememberOrder($order['order_number']);

        // Online payment: hand off to the gateway (intent).
        if ($method->isOnline()) {
            return $this->paymentPage($order, $method, site_url('checkout'));
        }

        // Offline (COD): confirm immediately and clear the cart. The SMS goes out
        // only when this request confirmed the order (not on a retry).
        if ((new OrderService())->confirmCod((int) $order['id'])) {
            (new SmsService())->sendForOrder('order_placed_cod', $order);
            (new OrderMailer())->newOrderAfterResponse((int) $order['id']);
        }
        (new CartService())->clear();

        return redirect()->to(site_url('checkout/confirmation/' . $order['order_number']));
    }

    /**
     * Pay for an unpaid online order later ("Pay now" in the account), while
     * its stock is still held.
     */
    public function pay(string $number)
    {
        $order = (new OrderModel())->findByNumber($number);
        if (! $order || ! $this->ownsOrder($order)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $back = is_logged_in() && (int) $order['user_id'] === $this->uid()
            ? site_url('account/orders/' . $order['order_number'])
            : site_url('cart');

        if ($order['payment_status'] === 'paid') {
            return redirect()->to(site_url('checkout/confirmation/' . $order['order_number']));
        }

        // Releases this order too if its hold has run out.
        (new OrderService())->releaseUnpaidOnlineOrders();
        $order = (new OrderModel())->find((int) $order['id']);

        $method = (new PaymentManager())->get((string) $order['payment_method']);
        if ($order['status'] !== 'pending' || $order['payment_status'] !== 'pending' || ! $method || ! $method->isOnline()) {
            $why = $order['status'] === 'cancelled'
                ? 'This order was cancelled' . ((int) $order['stock_restored'] === 1 && $order['payment_status'] === 'pending'
                    ? ' because it wasn’t paid within ' . OrderService::UNPAID_HOLD_MINUTES . ' minutes. Please place a new order.' : '.')
                : 'This order can’t be paid online.';

            return redirect()->to($back)->with('error', $why);
        }

        return $this->paymentPage($order, $method, $back);
    }

    /**
     * Create a gateway payment for the order and show the pay page.
     */
    private function paymentPage(array $order, \App\Libraries\Payment\PaymentServiceInterface $method, string $onError)
    {
        session()->set('pending_order', $order['order_number']);
        try {
            $intent = $method->createIntent($order);
            // F-002: Persist gateway order ID with payment record immediately
            if (! empty($intent['gateway_order_id'])) {
                (new \App\Models\PaymentModel())->where('order_id', $order['id'])
                    ->set(['provider_order' => $intent['gateway_order_id']])->update();
            }
        } catch (\RuntimeException $e) {
            session()->remove('pending_order');

            return redirect()->to($onError)->with('error', $e->getMessage());
        }

        return view('checkout/pay', [
            'meta'      => ['title' => 'Complete Payment — ' . store_name()],
            'order'     => $order,
            'intent'    => $intent,
            'holdUntil' => strtotime($order['created_at']) + OrderService::UNPAID_HOLD_MINUTES * 60,
        ]);
    }

    /**
     * Gateway callback verification (CSRF-exempt; verified by signature §31, F-002).
     */
    public function verifyPayment()
    {
        $payload = $this->request->getJSON(true) ?: $this->request->getPost();
        $number  = session()->get('pending_order') ?? ($payload['order_number'] ?? '');
        $order   = (new OrderModel())->findByNumber((string) $number);
        if (! $order) {
            return $this->jsonError('Order not found.', 404);
        }

        // Replay protection: if already paid, return success redirect without re-processing
        if ($order['payment_status'] === 'paid') {
            return $this->jsonSuccess('Payment already confirmed.', ['redirect' => site_url('checkout/confirmation/' . $order['order_number'])]);
        }

        $paymentModel = new \App\Models\PaymentModel();
        $payment      = $paymentModel->where('order_id', $order['id'])->first();
        if (! $payment) {
            return $this->jsonError('Payment record not found.', 404);
        }

        // F-002: Validate submitted gateway order ID matches persisted provider_order
        $submittedOrderId = (string) ($payload['razorpay_order_id'] ?? '');
        if ($payment['provider_order'] && $payment['provider_order'] !== $submittedOrderId) {
            log_message('critical', "Razorpay order ID mismatch on order {$order['order_number']}: expected {$payment['provider_order']}, got {$submittedOrderId}");
            return $this->jsonError('Payment verification failed: order mismatch.', 400);
        }

        // Verify cryptographic HMAC signature
        $method = (new PaymentManager())->get($order['payment_method']);
        if (! $method || ! $method->verify($payload)) {
            return $this->jsonError('Payment verification failed.', 400);
        }

        $paymentId = (string) ($payload['razorpay_payment_id'] ?? '');

        // F-002: Ensure payment ID has not been used on any other completed order
        if ($paymentId !== '') {
            $duplicate = $paymentModel->where('provider_ref', $paymentId)->where('status', 'captured')->first();
            if ($duplicate && (int) $duplicate['order_id'] !== (int) $order['id']) {
                log_message('critical', "Duplicate payment ID {$paymentId} attempted for order {$order['order_number']}");
                return $this->jsonError('This payment transaction has already been applied.', 400);
            }
        }

        // F-002: Server-to-server reconciliation with Razorpay API (amount, currency, captured/authorized status)
        if ($method instanceof \App\Libraries\Payment\RazorpayPaymentService && $paymentId !== '') {
            $remote = $method->fetchPayment($paymentId);
            if ($remote) {
                $expectedPaise = (int) round($order['total'] * 100);
                if ((int) ($remote['amount'] ?? 0) !== $expectedPaise) {
                    log_message('critical', "Razorpay amount mismatch for order {$order['order_number']}: expected {$expectedPaise}, got {$remote['amount']}");
                    return $this->jsonError('Payment verification failed: amount mismatch.', 400);
                }
                if (($remote['currency'] ?? '') !== ($order['currency'] ?? 'INR')) {
                    return $this->jsonError('Payment verification failed: currency mismatch.', 400);
                }
                if (! in_array($remote['status'] ?? '', ['captured', 'authorized'], true)) {
                    return $this->jsonError('Payment is not captured or authorized.', 400);
                }
            }
        }

        $justPaid = (new OrderService())->markPaid((int) $order['id'], $paymentId, $payload);
        session()->remove('pending_order');

        // Paid after the hold expired and the items sold out meanwhile: the
        // order stays cancelled and the admin refunds it (see OrderService::markPaid).
        if ((new OrderModel())->find((int) $order['id'])['status'] === 'cancelled') {
            try {
                (new OrderService())->updateStatus((int) $order['id'], 'refunded', 'Refunded automatically: the payment arrived after the items sold out.');
            } catch (\RuntimeException $e) {
                log_message('critical', 'Automatic refund for {n} failed, refund it by hand: {m}', ['n' => $order['order_number'], 'm' => $e->getMessage()]);
            }

            return $this->jsonError('Your payment went through, but these items sold out while the payment window was open. We will refund the full amount; no action is needed from you.', 409);
        }

        (new CartService())->clear();

        // One confirmation SMS and store email per order: only the request
        // that marked it paid sends them.
        if ($justPaid) {
            (new SmsService())->sendForOrder('order_confirmed', $order);
            (new OrderMailer())->newOrderAfterResponse((int) $order['id']);
        }

        return $this->jsonSuccess('Payment successful.', ['redirect' => site_url('checkout/confirmation/' . $order['order_number'])]);
    }

    public function confirmation(string $number)
    {
        $order = (new OrderModel())->findByNumber($number);
        if (! $order || ! $this->ownsOrder($order)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Post-purchase account offer, for guest orders only.
        $accountState = 'none'; // logged-in buyers already have an account
        if (! is_logged_in() && empty($order['user_id'])) {
            $accountState = (new UserModel())->findByEmail($order['email']) ? 'existing' : 'create';
        }

        return view('checkout/confirmation', [
            'meta'         => ['title' => 'Order Confirmed — ' . store_name()],
            'order'        => $order,
            'items'        => (new OrderItemModel())->forOrder((int) $order['id']),
            'accountState' => $accountState,
        ]);
    }

    /**
     * Create an account for a guest who just placed an order, link their
     * guest order(s) to it, and sign them in. Email comes from the order
     * (not the form) so it can't be spoofed.
     */
    public function claimAccount()
    {
        $rules = [
            'order_number'     => 'required',
            'password'         => 'required|min_length[8]',
            'password_confirm' => 'required|matches[password]',
        ];
        $messages = [
            'password'         => ['min_length' => 'Password must be at least 8 characters.'],
            'password_confirm' => ['matches' => 'Passwords do not match.'],
        ];
        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        $number = (string) $this->request->getPost('order_number');
        $order  = (new OrderModel())->findByNumber($number);

        // Only the guest who placed this order (this session) may claim it.
        if (! $order || ! $this->ownsOrder($order) || ! empty($order['user_id'])) {
            return redirect()->to(site_url('checkout/confirmation/' . $number))
                ->with('error', 'This order can no longer be linked to a new account.');
        }

        $users = new UserModel();
        if ($users->findByEmail($order['email'])) {
            return redirect()->to(site_url('login'))
                ->with('info', 'You already have an account with this email — please sign in to see your order.');
        }

        // Derive a name from the shipping address.
        $ship  = $order['shipping_address'] ? json_decode($order['shipping_address'], true) : [];
        $full  = trim($ship['full_name'] ?? '');
        $first = $full !== '' ? strtok($full, ' ') : 'Customer';
        $last  = trim((string) substr($full, strlen($first)));

        $userId = $users->insert([
            'first_name'    => $first,
            'last_name'     => $last !== '' ? $last : null,
            'email'         => strtolower(trim($order['email'])),
            'phone'         => $order['phone'],
            'password_hash' => $users->hashPassword((string) $this->request->getPost('password')),
            'role'          => 'customer',
            'status'        => 'active',
        ]);

        // Link this order and any other guest orders that used the same email.
        (new OrderModel())->where('email', $order['email'])->where('user_id', null)
            ->set(['user_id' => $userId])->update();

        // Sign in using the same session contract as Auth::establishSession.
        $user = $users->find($userId);
        session()->set([
            'user_id'    => $user['id'],
            'user_name'  => trim($user['first_name'] . ' ' . ($user['last_name'] ?? '')),
            'user_email' => $user['email'],
            'user_role'  => $user['role'],
        ]);

        return redirect()->to(site_url('account/orders/' . $number))
            ->with('success', 'Your account is ready — welcome to ' . store_name() . '.');
    }

    /** Record an order placed in this session (for guest confirmation access). */
    private function rememberOrder(string $number): void
    {
        $mine = session()->get('my_orders') ?? [];
        if (! in_array($number, $mine, true)) {
            $mine[] = $number;
            session()->set('my_orders', $mine);
        }
    }

    /** A buyer owns an order if logged in as its user, or placed it this session. */
    private function ownsOrder(array $order): bool
    {
        $uid = $this->uidOrNull();
        if ($uid !== null && (int) $order['user_id'] === $uid) {
            return true;
        }

        return in_array($order['order_number'], session()->get('my_orders') ?? [], true);
    }
}
