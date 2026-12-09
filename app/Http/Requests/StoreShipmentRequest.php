<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

//Validator for data submitted by the shipment form
class StoreShipmentRequest extends FormRequest
{
    public function rules(): array
    {
        $measurement = ['bail', 'required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:9999999.999'];

        return [
            ...$this->addressRules('from_address'),
            ...$this->addressRules('to_address'),
            'weight' => $measurement,
            'length' => $measurement,
            'width' => $measurement,
            'height' => $measurement,
        ];
    }

    private function addressRules(string $address): array
    {
        return [
            $address => ['required', 'array:name,street1,street2,city,state,zip,country,phone'],
            "$address.name" => ['required', 'string', 'max:255'],
            "$address.street1" => ['required', 'string', 'max:255'],
            "$address.street2" => ['nullable', 'string', 'max:255'],
            "$address.city" => ['required', 'string', 'max:255'],
            "$address.state" => ['required', 'string', 'alpha:ascii', 'size:2'],
            "$address.zip" => ['required', 'string', 'regex:/\A[0-9]{5}(?:-[0-9]{4})?\z/'],
            "$address.country" => ['required', 'string', 'in:US'],
            "$address.phone" => ['nullable', 'string', 'max:255'],
        ];
    }
}
