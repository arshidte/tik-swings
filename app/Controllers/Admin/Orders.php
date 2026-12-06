<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\OrderItemModel;
use App\Models\OrderModel;
use App\Models\OrderStatusHistoryModel;
use App\Models\ShipmentModel;
use App\Services\OrderService;

class Orders extends BaseController
{
    public function index(): string
    {
        $model  = new OrderModel();
        $status = $this->request->getGet('status');
        $q      = trim((string) $this->request->getGet('q'));
        if ($status) {
            $model->where('status', $status);
        }
        if ($q !== '') {
            $model->groupStart()
                ->like('order_number', $q)->orLike('email', $q)->orLike('phone', $q)
                ->groupEnd();
        }
        $orders = $model->orderBy('id', 'DESC')->paginate(20);

        return view('admin/orders/index', [
            'title'  => 'Orders',
            'orders' => $orders,
            'pager'  => $model->pager,
            'status' => $status,
            'q'      => $q,
            'total'  => $model->pager->getTotal('default'),
        ]);
    }

    public function show(int $id): string
    {
        $order = (new OrderModel())->find($id);
        if (! $order) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('admin/orders/show', [
            'title'    => 'Order ' . $order['order_number'],
            'order'    => $order,
            'items'    => (new OrderItemModel())->forOrder($id),
            'history'  => (new OrderStatusHistoryModel())->forOrder($id),
            'shipment' => (new ShipmentModel())->forOrder($id),
            // Current status first, then only the moves OrderService allows from it.
            'statuses' => array_merge([$order['status']], OrderService::nextStatuses($order)),
            'couriers' => ['a1parcel' => 'A1 Parcel Service', 'apscargo' => 'APS Cargo'],
        ]);
    }

    public function saveShipment(int $id)
    {
        $order = (new OrderModel())->find($id);
        if (! $order) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $carrier        = $this->request->getPost('carrier');
        $trackingNumber = trim((string) $this->request->getPost('tracking_number'));
        $mobile         = trim((string) $this->request->getPost('mobile'));

        if (! in_array($carrier, ['a1parcel', 'apscargo'], true) || $trackingNumber === '' || $mobile === '') {
            return redirect()->back()->with('error', 'Courier, tracking number and mobile are all required.');
        }

        try {
            $dispatched = (new OrderService())->ship($id, $carrier, $trackingNumber, $mobile, (int) session()->get('user_id'));
        } catch (\DomainException|\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->to(site_url('admin/orders/' . $id))
            ->with('success', $dispatched ? 'Shipping details saved and order marked shipped.' : 'Shipping details updated.');
    }

    public function updateStatus(int $id)
    {
        $status = (string) $this->request->getPost('status');
        $note   = (string) $this->request->getPost('note');

        try {
            $result = (new OrderService())->updateStatus($id, $status, $note ?: null, (int) session()->get('user_id'));
        } catch (\DomainException|\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $message = 'Order status updated.';
        if ($refund = $result['refund']) {
            $message .= ' Refund ' . $refund['id'] . ' of ' . price($refund['amount']) . ' issued through Razorpay.';
        }
        if ($result['manual_refund']) {
            $message .= ' This order had no online payment to refund: return the money to the customer yourself.';
        }
        if ($result['stock_kept']) {
            $message .= ' Stock was not restored because the order had been delivered: add the items back once they are returned.';
        }

        return redirect()->to(site_url('admin/orders/' . $id))->with('success', $message);
    }
}
