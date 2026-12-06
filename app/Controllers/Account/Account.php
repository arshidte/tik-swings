<?php

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Models\AddressModel;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\OrderStatusHistoryModel;
use App\Models\ShipmentModel;
use App\Models\UserModel;
use App\Services\OrderService;

class Account extends BaseController
{
    private function uid(): int
    {
        return (int) session()->get('user_id');
    }

    public function index()
    {
        $orders = new OrderModel();

        return view('account/dashboard', [
            'meta'        => ['title' => 'My Account — ' . store_name()],
            'user'        => (new UserModel())->find($this->uid()),
            'recentOrders' => $orders->recentForUser($this->uid(), 3),
            'orderCount'  => $orders->countForUser($this->uid()),
            'addressCount' => count((new AddressModel())->forUser($this->uid())),
            'active'      => 'dashboard',
        ]);
    }

    public function orders()
    {
        $model  = new OrderModel();
        $orders = $model->where('user_id', $this->uid())->orderBy('created_at', 'DESC')->paginate(10);

        return view('account/orders', [
            'meta'   => ['title' => 'My Orders — ' . store_name()],
            'orders' => $orders,
            'pager'  => $model->pager,
            'active' => 'orders',
        ]);
    }

    public function orderDetail(string $number)
    {
        $order = (new OrderModel())->where('order_number', $number)->where('user_id', $this->uid())->first();
        if (! $order) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('account/order_detail', [
            'meta'    => ['title' => 'Order ' . $order['order_number'] . ' — ' . store_name()],
            'order'   => $order,
            'items'    => (new OrderItemModel())->forOrder((int) $order['id']),
            'history'  => (new OrderStatusHistoryModel())->forOrder((int) $order['id']),
            'shipment' => (new ShipmentModel())->forOrder((int) $order['id']),
            'active'   => 'orders',
        ]);
    }

    public function cancelOrder(string $number)
    {
        $order = (new OrderModel())->where('order_number', $number)->where('user_id', $this->uid())->first();
        if (! $order) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if (! in_array($order['status'], ['pending', 'confirmed'], true)) {
            return redirect()->back()->with('error', 'This order is already being processed or shipped and cannot be cancelled directly.');
        }

        try {
            $refund = (new OrderService())->updateStatus((int) $order['id'], 'cancelled', 'Cancelled by customer from account portal')['refund'];
        } catch (\Throwable $e) {
            log_message('error', 'Customer cancel of {n} failed: {m}', ['n' => $number, 'm' => $e->getMessage()]);

            return redirect()->back()->with('error', 'We couldn’t cancel this order right now. Please try again in a few minutes, or contact us.');
        }

        $message = 'Your order has been cancelled.';
        if ($refund) {
            $message .= ' A refund of ' . price($refund['amount']) . ' has been sent to your original payment method; it usually reaches you in 5–7 working days.';
        }

        return redirect()->to(site_url('account/orders/' . $number))->with('success', $message);
    }

    public function addresses()
    {
        return view('account/addresses', [
            'meta'      => ['title' => 'My Addresses — ' . store_name()],
            'addresses' => (new AddressModel())->forUser($this->uid()),
            'active'    => 'addresses',
        ]);
    }

    public function saveAddress()
    {
        $model = new AddressModel();
        $id    = (int) $this->request->getPost('id');
        $data  = [
            'user_id'   => $this->uid(),
            'label'     => $this->request->getPost('label'),
            'full_name' => $this->request->getPost('full_name'),
            'phone'     => AddressModel::normalizePhone($this->request->getPost('phone')),
            'line1'     => $this->request->getPost('line1'),
            'line2'     => $this->request->getPost('line2'),
            'city'      => $this->request->getPost('city'),
            'state'     => $this->request->getPost('state'),
            'pincode'   => AddressModel::normalizePincode($this->request->getPost('pincode')),
            'is_default' => $this->request->getPost('is_default') ? 1 : 0,
        ];

        if ($id) {
            $owned = $model->where('user_id', $this->uid())->find($id);
            if (! $owned) {
                return redirect()->to(site_url('account/addresses'))->with('error', 'Address not found.');
            }
            if (! $model->update($id, $data)) {
                return redirect()->back()->withInput()->with('errors', $model->errors());
            }
        } else {
            if (! $model->insert($data)) {
                return redirect()->back()->withInput()->with('errors', $model->errors());
            }
            $id = $model->getInsertID();
        }
        if ($data['is_default']) {
            $model->makeDefault($this->uid(), $id);
        }

        return redirect()->to(site_url('account/addresses'))->with('success', 'Address saved.');
    }

    public function deleteAddress()
    {
        $id    = (int) $this->request->getPost('id');
        $model = new AddressModel();
        if ($model->where('user_id', $this->uid())->find($id)) {
            $model->delete($id);
        }

        return redirect()->to(site_url('account/addresses'))->with('success', 'Address removed.');
    }

    public function updateProfile()
    {
        $users = new UserModel();
        $data  = [
            'first_name' => $this->request->getPost('first_name'),
            'last_name'  => $this->request->getPost('last_name'),
            'phone'      => AddressModel::normalizePhone($this->request->getPost('phone')),
        ];
        $rules = [
            'first_name' => 'required|max_length[80]',
            'phone'      => 'permit_empty|' . AddressModel::PHONE_RULE,
        ];
        if (! $this->validateData($data, $rules, ['phone' => ['regex_match' => AddressModel::PHONE_MESSAGE]])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $users->update($this->uid(), $data);
        session()->set('user_name', trim($data['first_name'] . ' ' . $data['last_name']));

        return redirect()->to(site_url('account'))->with('success', 'Profile updated.');
    }
}
