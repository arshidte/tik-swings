<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\CouponModel;

class Coupons extends BaseController
{
    public function index(): string
    {
        $model   = new CouponModel();
        $coupons = $model->orderBy('id', 'DESC')->paginate(20);

        return view('admin/coupons', [
            'title'   => 'Coupons',
            'coupons' => $coupons,
            'pager'   => $model->pager,
        ]);
    }

    public function store()
    {
        $model = new CouponModel();
        $data  = [
            'code'         => strtoupper(trim((string) $this->request->getPost('code'))),
            'description'  => $this->request->getPost('description'),
            'type'         => $this->request->getPost('type') === 'fixed' ? 'fixed' : 'percent',
            'value'        => (float) $this->request->getPost('value'),
            'min_order'    => (float) $this->request->getPost('min_order'),
            'max_discount' => $this->request->getPost('max_discount') ?: null,
            'usage_limit'  => $this->request->getPost('usage_limit') ?: null,
            // The date picker gives a day; the coupon works until the end of it.
            'expires_at'   => ($d = $this->request->getPost('expires_at')) ? $d . ' 23:59:59' : null,
            'status'       => $this->request->getPost('status') ?: 'active',
        ];
        $rules = [
            'expires_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
            'code'  => 'required|max_length[40]|is_unique[coupons.code]',
            'value' => 'required|numeric|greater_than[0]' . ($data['type'] === 'percent' ? '|less_than_equal_to[100]' : ''),
        ];
        $messages = [
            'code'  => ['required' => 'Enter a coupon code.', 'is_unique' => 'A coupon with code ' . $data['code'] . ' already exists.'],
            'value' => [
                'required'              => 'Enter a discount value.',
                'greater_than'          => 'The discount must be more than 0.',
                'less_than_equal_to'    => 'A percentage discount can’t be more than 100%.',
            ],
        ];
        if (! $this->validateData($data, $rules, $messages)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }
        $model->insert($data);

        return redirect()->to(site_url('admin/coupons'))->with('success', 'Coupon created.');
    }
}
