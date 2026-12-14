<?php

namespace App\Http\Requests;

use App\Models\ChecklistResult;
use App\Traits\ConsumesExternalService;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ChecklistResultRequest extends FormRequest
{
    use ConsumesExternalService;

    public string $baseUri, $secret;
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tenant_id' => 'required|integer',
            'checklist_id' => ['required', 'integer', Rule::exists('checklists', 'id')->where('tenant_id', $this->tenant_id)],
            'custom_form_id' => 'required|integer',
            'employee_id' => 'nullable|integer',
            'asset_id' => 'nullable|integer',
            'room_id' => 'nullable|integer',
            'floor_id' => 'nullable|integer',
            'location_id' => 'nullable|integer',
            'checklist_name' => 'nullable|string|max:255',
            'checklist_desc' => 'nullable|string|max:255',
            'employee_name' => 'nullable|string|max:255',
            'allotment_code' => 'nullable|string|max:255',
            'allotment_name' => 'nullable|string|max:255',
            'asset_name' => 'nullable|string|max:255',
            'room_name' => 'nullable|string|max:255',
            'floor_name' => 'nullable|string|max:255',
            'location_code' => 'nullable|string|max:255',
            'location_name' => 'nullable|string|max:255',
            'allotment' => 'required|in:location,floor,room,asset',
            'is_checked' => 'required|boolean',
            'period' => 'required|in:hour,day,week,two weeks,month,two months,quarter,half year,year',
            'started_at' => 'required|date',
            'ended_at' => 'required|date|after:started_at',
            'filled_at' => 'nullable|date',
            'has_geolocation' => 'required|boolean',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'has_abnormal_answer' => 'required|boolean',
            'is_overdue' => 'required|boolean',
            'need_approval' => 'required|boolean',
            'has_save_to_draft' => 'required|boolean',
            'total_reject' => 'required|integer',
            'reject_reason' => 'nullable|string|max:255',
            'approved_by' => 'nullable|string|max:255',
            'timezone' => 'nullable|string|max:255',
            'is_finished' => 'required|boolean',
            'status' => 'required|in:draft,posted',
            'back_to_draft_by' => 'nullable|string|max:255',
            'deleted_by' => 'nullable|string|max:255',
        ];
    }

    public function store()
    {
        $checklistResult = ChecklistResult::create($this->validated());

        // Start : Update Custom Form ID

        $this->baseUri = config('services.files.base_uri');

        $this->secret = config('services.files.secret');

        $data = [
            'tenant_id' => $checklistResult->tenant_id,
            'source' => 'checklist_result',
            'source_id' => $checklistResult->id
        ];

        try {
            $response = (object) $this->performRequest('PUT', '/api/custom_forms/' . $this->custom_form_id, $data);

            $checklistResult->is_checked = true;

            $checklistResult->is_finished = ($checklistResult->status == 'posted') ? true : false;

            $checklistResult->save();
        } catch (GuzzleException $exception) {
            Log::error('Custom form link could not be confirmed.', [
                'tenant_id' => $checklistResult->tenant_id,
                'checklist_result_id' => $checklistResult->id,
                'custom_form_id' => $checklistResult->custom_form_id,
                'exception' => $exception,
            ]);
            throw new HttpException(502, 'The checklist result was created, but its custom form link could not be confirmed.', $exception);
        }

        if ($response->status_code !== 200) {
            Log::error('Custom form link failed.', [
                'tenant_id' => $checklistResult->tenant_id,
                'checklist_result_id' => $checklistResult->id,
                'custom_form_id' => $checklistResult->custom_form_id,
                'status' => $response->status_code,
            ]);
            throw new HttpException(502, 'The checklist result was created, but its custom form link failed.');
        }

        // End : Update Custom Form ID

        return $checklistResult;
    }

    public function update(ChecklistResult $checklistResult)
    {
        $checklistResult->update($this->validated());

        return $checklistResult;
    }
}
