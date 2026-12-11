<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use JsonException;

class CustomFormStatusUpdater
{
    public function handle(string $payload): void
    {
        try {
            $message = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            Log::warning('Received invalid custom form update JSON.');

            return;
        }

        $source = data_get($message, 'data.source');
        if (! is_string($source) || $source === '') {
            Log::warning('Custom form update is missing its source.');

            return;
        }

        if ($source !== 'checklist_result') {
            return;
        }

        $validator = Validator::make($message, [
            'custom_form_id' => 'required|integer|min:1',
            'data.id' => 'required|integer|min:1|same:custom_form_id',
            'data.tenant_id' => 'required|integer|min:1',
            'data.source' => 'required|in:checklist_result',
            'data.source_id' => 'required|integer|min:1',
            'data.form_template_id' => 'required|integer|min:1',
            'data.status' => 'required|in:draft,posted',
        ]);

        if ($validator->fails()) {
            Log::warning('Received invalid checklist custom form update.', [
                'fields' => array_keys($validator->errors()->messages()),
            ]);

            return;
        }

        $data = $validator->validated();

        $form = $data['data'];

        if ($form['source'] === 'checklist_result') {
            $query = DB::table('checklist_results')
                ->where('id', $form['source_id'])
                ->where('custom_form_id', $data['custom_form_id'])
                ->where('tenant_id', $form['tenant_id'])
                ->whereNull('deleted_at');

            if ($query->update(['status' => $form['status'], 'has_abnormal_answer' => $form['has_abnormal_answer'] ?? false]) === 0 && ! $query->exists()) {
                Log::warning('Custom form update did not match a checklist result.', [
                    'custom_form_id' => $data['custom_form_id'],
                    'checklist_result_id' => $form['source_id'],
                    'tenant_id' => $form['tenant_id'],
                ]);
            }
        }
    }
}
