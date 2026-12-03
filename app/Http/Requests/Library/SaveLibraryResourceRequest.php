<?php

namespace App\Http\Requests\Library;

use App\Services\ResourceLibrary\LibraryException;
use App\Support\Library\VideoUploadRules;
use Illuminate\Foundation\Http\FormRequest;

class SaveLibraryResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $updating = $this->isMethod('PUT') || $this->isMethod('PATCH');

        $rules = [
            'title' => 'required|string|max:255',
            'type' => ($updating ? 'nullable' : 'required').'|in:'.implode(',', array_keys(config('resource_library.types'))),
            'url' => ($updating ? 'nullable' : 'nullable|required_without_all:uploaded_path,file').'|string|max:500',
            'file' => 'nullable|file|max:51200|mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,gif',
            'uploaded_path' => 'nullable|string|starts_with:incoming/',
            'original_filename' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'allow_download' => 'nullable|boolean',
            'storage_mode' => 'nullable|in:encrypted,mp4',
        ];

        if ($updating) {
            return $rules;
        }

        return $rules + [
            'targets' => 'nullable|array',
            'targets.*.type' => 'required|string|in:lesson,unit,general',
            'targets.*.key' => 'nullable|string',
            'excluded_student_ids' => 'nullable|array',
            'excluded_student_ids.*' => 'integer',
            'audience_mode' => 'nullable|string|in:inherit,shared,groups',
            'group_ids' => 'nullable|array',
            'group_ids.*' => 'integer',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                VideoUploadRules::assertFromResourcePayload($this->validated(), $this->file('file'));
            } catch (LibraryException $e) {
                $field = $e->errorCode === 'video_too_large' ? 'file' : 'storage_mode';
                $validator->errors()->add($field, $e->getMessage());
            }
        });
    }
}
