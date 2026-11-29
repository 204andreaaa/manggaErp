<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A finished working period of an employee who was later taken on again. */
class EmployeeEmploymentPeriod extends Model
{
    protected $connection = 'master';

    protected $fillable = [
        'employee_id', 'join_date', 'exit_date', 'exit_status', 'exit_reason',
        'position', 'department', 'employment_status', 'recorded_by',
    ];

    protected $casts = [
        'join_date' => 'date',
        'exit_date' => 'date',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
