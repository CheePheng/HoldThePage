<?php

namespace App\Http\Requests;

use App\Writing\PageCopy;

final class CopyRequest extends DecisionRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'copy' => ['required', 'array:title,description,headline,intro,sections,questions'],
            'copy.title' => ['required', 'string', 'max:120'],
            'copy.description' => ['required', 'string', 'max:300'],
            'copy.headline' => ['required', 'string', 'max:160'],
            'copy.intro' => ['required', 'string', 'max:2000'],
            'copy.sections' => ['required', 'array', 'min:1', 'max:8'],
            'copy.sections.*.heading' => ['required', 'string', 'max:160'],
            'copy.sections.*.body' => ['required', 'string', 'max:3000'],
            'copy.questions' => ['required', 'array', 'min:1', 'max:8'],
            'copy.questions.*.question' => ['required', 'string', 'max:300'],
            'copy.questions.*.answer' => ['required', 'string', 'max:2000'],
        ];
    }

    public function pageCopy(): PageCopy
    {
        return PageCopy::fromArray((array) $this->validated('copy'));
    }
}
