<?php

namespace App\Http\Requests;

/** One fact that was missing on the sheet, as the client told it. */
final class FactRequest extends DecisionRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'fact' => ['required', 'string', 'regex:/^(?:phone|price-\d{1,2})$/'],
            'value' => ['required', 'string', $this->isPhone() ? 'regex:/^0\d{1,2}-\d{3,4} \d{4}$/' : 'regex:/^(?:RM ?)?[1-9]\d?(?:[.,]\d0)?$/i'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['value.regex' => $this->isPhone() ? 'A phone number looks like 07-555 0123.' : 'A price looks like 8 or 8.50.'];
    }

    public function fact(): string
    {
        return $this->string('fact')->value();
    }

    /** The phone number, or the price in sen. */
    public function value(): string|int
    {
        $value = $this->string('value')->value();

        return $this->isPhone() ? $value : (int) round(100 * (float) str_replace(',', '.', (string) preg_replace('/^RM ?/i', '', $value)));
    }

    private function isPhone(): bool
    {
        return $this->input('fact') === 'phone';
    }
}
