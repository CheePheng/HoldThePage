<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Every decision names the ticket the person saw, so two people can't undo each other's work without noticing. */
class DecisionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['ticket' => ['required', 'integer', 'min:0']];
    }

    public function ticket(): int
    {
        return $this->integer('ticket');
    }
}
