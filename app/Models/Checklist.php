<?php

namespace App\Models;

use DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Checklist extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'form_template_id',
        'code',
        'name',
        'quantity',
        'period',
        'started_time_at',
        'ended_time_at',
        'mon',
        'tue',
        'wed',
        'thu',
        'fri',
        'sat',
        'sun',
        'need_approval',
        'has_save_to_draft',
        'has_unfinish_notification',
        'notification_started_at'
    ];

    public function checklistTargetDetail()
    {
        return $this->hasMany(ChecklistTargetDetail::class, 'checklist_id');
    }
}
