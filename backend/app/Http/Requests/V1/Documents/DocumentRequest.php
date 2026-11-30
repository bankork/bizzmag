<?php

namespace App\Http\Requests\V1\Documents;

use App\Domain\Documents\Models\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Names one invoice or receipt, and for email the address to send it to
 * (FR-RCT-005, FR-RCT-009).
 */
class DocumentRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'document_id' => ['required', 'integer', 'min:1'],
            'email' => [$this->routeIs('*.email') ? 'required' : 'prohibited', 'email:rfc', 'max:190'],
        ];
    }

    public function type(): DocumentType
    {
        return DocumentType::from((string) $this->validated('document_type'));
    }

    public function documentId(): int
    {
        return (int) $this->validated('document_id');
    }

    public function email(): string
    {
        return trim((string) $this->validated('email'));
    }
}
