<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A scanned document of an employee, stored on the private "local" disk. */
class EmployeeDocument extends Model
{
    protected $connection = 'master';

    protected $fillable = ['employee_id', 'type', 'file_path', 'original_name', 'notes', 'uploaded_by'];

    public const TYPES = [
        'ktp' => 'KTP',
        'npwp' => 'NPWP',
        'kk' => 'Kartu Keluarga',
        'ijazah' => 'Ijazah',
        'cv' => 'CV',
        'contract' => 'Kontrak Kerja',
        'bpjs' => 'Kartu BPJS',
        'other' => 'Lainnya',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
