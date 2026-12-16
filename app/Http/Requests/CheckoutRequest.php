<?php

namespace App\Http\Requests;

use App\Services\Desk;
use Illuminate\Foundation\Http\FormRequest;

final class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->is('desk/*')
            ? Desk::can('orders.counter_sale')
            : $this->user()?->kind === 'customer';
    }

    public function rules(): array
    {
        $walkIn = $this->is('desk/*') && $this->input('method') === 'pickup'
            && $this->boolean('cashNow') && $this->boolean('releaseNow');

        return [
            'branch_id' => 'required|integer',
            'items' => 'required|string|max:1000',
            'method' => 'required|in:pickup,delivery',
            'name' => 'required|string|max:120',
            'phone' => [$walkIn ? 'nullable' : 'required', 'string', 'max:30', 'regex:/^[+0-9][0-9 ()-]{6,29}$/D'],
            'address' => 'nullable|required_if:method,delivery|string|max:500',
            'total' => 'required|integer|min:1',
            'cashNow' => 'sometimes|boolean',
            'releaseNow' => 'sometimes|boolean',
            'direct' => 'sometimes|boolean',
            'currency' => 'sometimes|string|size:3',
        ];
    }
}
