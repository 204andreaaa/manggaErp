<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Employee documents are sensitive: HRD (and superadmin) upload and delete them; they
 * are opened by whoever may see the employee's sensitive data, never by a public link.
 */
class EmployeeDocumentController extends Controller
{
    private const DISK = 'local';

    public static function canManage($user): bool
    {
        return $user->hasPermission('employees.update') && Employee::viewerSeesSensitive($user);
    }

    public function store(Request $request, Employee $employee)
    {
        abort_unless(self::canManage($request->user()), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(EmployeeDocument::TYPES))],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['file.max' => 'Ukuran file maksimal 5 MB.', 'file.mimes' => 'File harus PDF atau gambar (JPG, PNG, WEBP).']);

        $file = $request->file('file');
        EmployeeDocument::create([
            'employee_id' => $employee->id,
            'type' => $data['type'],
            'file_path' => $file->store('employee-documents/'.$employee->id, self::DISK),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'notes' => $data['notes'] ?? null,
            'uploaded_by' => $request->user()->id,
        ]);

        return redirect(route('erp.hr.employees.show', $employee).'#documents')->with('success', 'Dokumen berhasil diunggah.');
    }

    public function show(Request $request, Employee $employee, EmployeeDocument $document)
    {
        abort_unless($document->employee_id === $employee->id, 404);
        abort_unless($employee->sensitiveVisibleTo($request->user()), 403);
        abort_unless(Storage::disk(self::DISK)->exists($document->file_path), 404);

        return Storage::disk(self::DISK)->response($document->file_path, $document->original_name);
    }

    public function destroy(Request $request, Employee $employee, EmployeeDocument $document)
    {
        abort_unless($document->employee_id === $employee->id, 404);
        abort_unless(self::canManage($request->user()), 403);

        Storage::disk(self::DISK)->delete($document->file_path);
        $document->delete();

        return redirect(route('erp.hr.employees.show', $employee).'#documents')->with('success', 'Dokumen dihapus.');
    }
}
