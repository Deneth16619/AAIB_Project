<?php

namespace App\Http\Requests\Ticketing;

use App\Enums\Ticketing\TicketPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('tickets.create')
            && (! $this->hasFile('attachments') || $this->user()->can('ticket_attachments.create'));
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'category_id' => ['required', Rule::exists('ticket_categories', 'id')->where('is_active', true)],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'asset_id' => ['nullable', 'integer'],
            // Size, type and content are checked in AttachmentService.
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file'],
        ];
    }

    public function attributes(): array
    {
        return ['category_id' => 'category', 'asset_id' => 'asset'];
    }
}
