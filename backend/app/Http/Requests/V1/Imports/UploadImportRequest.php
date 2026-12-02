<?php

namespace App\Http\Requests\V1\Imports;

use App\Domain\Imports\Models\ImportType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An import file (FR-IMP-001): CSV or XLSX, at most 5 MB, checked by its
 * content as well as its name.
 */
class UploadImportRequest extends FormRequest
{
    public const MAX_KILOBYTES = 5120;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ImportType::class)],
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:csv,txt,xlsx', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Choose a file to upload.',
            'file.max' => 'The file is larger than 5 MB. Split it into smaller files.',
            'file.extensions' => 'Upload a CSV or Excel (.xlsx) file.',
            'file.mimetypes' => 'Upload a CSV or Excel (.xlsx) file.',
        ];
    }

    public function importType(): ImportType
    {
        return ImportType::from((string) $this->validated('type'));
    }
}
