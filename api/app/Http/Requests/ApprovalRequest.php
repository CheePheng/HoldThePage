<?php

namespace App\Http\Requests;

final class ApprovalRequest extends DecisionRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [...parent::rules(), 'reason' => ['required', 'string', 'min:3', 'max:200']];
    }
}
