<?php

namespace App\Http\Requests;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->can('expenses.create') || $user->can('expenses.approve'));
    }

    /**
     * The mobile API may leave out ownership (older app versions): the vehicle is then saved as a company vehicle.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $vehicle = $this->route('vehicle');
        $ownershipRequired = ! $this->is('api/*');

        return [
            'name' => ['nullable', 'string', 'max:100'],
            'registration_number' => [
                'required',
                'string',
                'max:32',
                Rule::unique('vehicles', 'registration_number')->ignore($vehicle?->id),
            ],
            'ownership' => [$ownershipRequired ? 'required' : 'nullable', Rule::in(array_keys(Vehicle::OWNERSHIPS))],
            'make_model' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ownership.required' => 'Choose whether this is a company vehicle or a non-company vehicle.',
            'ownership.in' => 'Choose Company Vehicle or Non-Company Vehicle.',
        ];
    }
}
