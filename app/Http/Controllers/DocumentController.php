<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentCopy;
use App\Models\Department;
use App\Models\DocumentRevision;
use App\Models\DocumentRegistration;
use App\Models\DocumentNote;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Yajra\DataTables\Facades\DataTables;
use Carbon\Carbon;
use Carbon\CarbonInterval;
use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

class DocumentController extends Controller
{

private function resolveDepartmentGroup($deptId)
{
    $groups = [
        'HRGAIT' => [2,3,5],
    ];

    // Kalau string HRGAIT
    if (array_key_exists($deptId, $groups)) {
        return $groups[$deptId];
    }

    // Kalau numeric dan termasuk dalam group
    foreach ($groups as $group) {
        if (in_array($deptId, $group)) {
            return $group;
        }
    }

    return [$deptId];
}

    public function index()
{
    $departmentIds = auth()->user()->departments->pluck('id');

    // Tahap 1: Belum dikonfirmasi diterima
    $pendingReceive = DocumentCopy::with('registration')
        ->whereIn('department_id', $departmentIds)
        ->whereNull('received_at')
        ->whereHas('registration', fn($q) => $q->where('status', 'Published'))
        ->latest()
        ->get();

    // Tahap 2: Sudah diterima, belum disosialisasikan
    $pendingSocialize = DocumentCopy::with('registration')
        ->whereIn('department_id', $departmentIds)
        ->whereNotNull('received_at')
        ->whereNull('socialization_date')
        ->whereHas('registration', fn($q) => $q->where('status', 'Published'))
        ->latest()
        ->get();

    // Tahap 3: Copy versi LAMA yang sudah tersalip revisi baru → perlu ditarik MR
    $pendingTaken = DocumentCopy::with('registration')
        ->whereIn('department_id', $departmentIds)
        ->whereNotNull('received_at')          // pernah diterima secara fisik
        ->where('copies_taken', false)
        ->whereHas('registration', function ($q) {
            $q->where('status', 'Published')
              ->whereHas('currentDocument', function ($q2) {
                  // registrasi ini BUKAN registrasi aktif terbaru untuk document_number tsb
                  $q2->whereColumn('documents.registration_id', '!=', 'document_registrations.id');
              });
        })
        ->latest()
        ->get();

    $departments = Department::orderBy('name')->get();

    // Chart Dashboard: hanya untuk user departemen Management Representative
    $isMR = $this->isMR(auth()->user());

    $docTypeCounts = collect();
    $socializationCounts = collect();

    if ($isMR) {
        $chart = $this->buildChartData(null, null);
        $docTypeCounts = $chart['docTypeCounts'];
        $socializationCounts = $chart['socializationCounts'];
    }

    return view('mr.archive-document', compact(
        'departments', 'pendingReceive', 'pendingSocialize', 'pendingTaken',
        'isMR', 'docTypeCounts', 'socializationCounts'
    ));
}

    public function chartData(Request $request)
    {
        if (!$this->isMR(auth()->user())) {
            abort(403);
        }

        $chart = $this->buildChartData($request->input('from'), $request->input('to'));

        return response()->json([
            'docTypeCounts'       => $chart['docTypeCounts'],
            'socializationCounts' => $chart['socializationCounts'],
        ]);
    }

    private function buildChartData($from, $to)
    {
        $query = DocumentRegistration::query();

        if ($from) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $query->whereDate('created_at', '<=', $to);
        }

        $docTypeCounts = (clone $query)
            ->selectRaw('document_type, count(*) as total')
            ->groupBy('document_type')
            ->pluck('total', 'document_type');

        $socializationByType = [];

        (clone $query)->with('copies')->get()->each(function ($registration) use (&$socializationByType) {
            $type = $registration->document_type ?: 'Unknown';

            if (!isset($socializationByType[$type])) {
                $socializationByType[$type] = ['Sudah Disosialisasikan' => 0, 'Belum Disosialisasikan' => 0];
            }

            $isSocialized = $registration->copies->isNotEmpty()
                && $registration->copies->every(fn ($copy) => !is_null($copy->socialization_date));

            $isSocialized
                ? $socializationByType[$type]['Sudah Disosialisasikan']++
                : $socializationByType[$type]['Belum Disosialisasikan']++;
        });

        return [
            'docTypeCounts' => $docTypeCounts,
            'socializationCounts' => collect($socializationByType),
        ];
    }

    public function create()
    {
        $departments = Department::whereNotIn('id', [2,3,5,11,15,18,20,21])
    ->orderBy('name')
    ->get();
        return view('mr.create-document', compact('departments'));
    }

    public function portal()
    {
        $departments = Department::orderBy('name')->get();

        return view('mr.document-portal', compact('departments'));
    }

    private function isMR($user)
    {
        return $user->departments()
            ->where('name', 'Management Representative')
            ->exists();
    }

    private function buildDocumentFileUrl($documentType, $deptId, $filePath)
    {
        if (!$filePath || !$deptId || !$documentType) {
            return null;
        }

        $docType = strtolower(str_replace(' ', '_', trim($documentType)));

        return url("documents/{$docType}/{$deptId}/{$filePath}");
    }

    // Dokumen tipe "other" boleh tanpa nomor → diidentifikasi lewat judul.
    private function byNumberOrTitle($model, $number, $title)
    {
        return $number
            ? $model::where('document_number', $number)
            : $model::whereNull('document_number')->where('document_title', $title);
    }

    private function validateDocumentNumber($number, $submissionType, $ignoreRegId = null, $title = null)
{
    $document = $this->byNumberOrTitle(Document::class, $number, $title)->first();

    if (in_array($submissionType, ['Revision', 'Obsolete'])) {
        if (!$document) {
            return 'Nomor dokumen tidak ditemukan.';
        }
        if (!$document->is_active) {
            return 'Dokumen sudah obsolete, tidak bisa direvisi/di-obsolete lagi.';
        }
    }

    if ($submissionType === 'New Release' && $document) {
        return 'Nomor dokumen sudah terdaftar (aktif/obsolete), gunakan nomor lain.';
    }

    $pending = $this->byNumberOrTitle(DocumentRegistration::class, $number, $title)
        ->whereNotIn('status', ['Published', 'Rejected'])
        ->when($ignoreRegId, fn($q) => $q->where('id', '!=', $ignoreRegId))
        ->exists();

    if ($pending) {
        return 'Masih ada registrasi lain untuk nomor ini yang belum selesai.';
    }

    return null;
}

    // Satu-satunya tempat yang boleh menyimpan file dokumen, dipakai oleh
    // store() dan update() supaya nama file & lokasinya selalu konsisten
    // dengan yang diasumsikan oleh download link (data(), authorized(), portal, dst).
    private function storeDocumentFile($file, $docType, $deptFrom, $docNumber, $docTitle)
    {
        $docType = strtolower(str_replace(' ', '_', $docType));
        $destinationPath = "/home/abimany3/public_html/documents/{$docType}/{$deptFrom}";

        if (!file_exists($destinationPath)) {
            mkdir($destinationPath, 0777, true);
        }

        $extension = strtolower($file->getClientOriginalExtension());

        $baseName = $docNumber . '_' . $docTitle;
        $baseName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $baseName);
        $baseName = preg_replace('/_+/', '_', $baseName);
        $baseName = trim($baseName, '_');

        $filename = $baseName . '.' . $extension;

        $i = 1;
        while (file_exists($destinationPath . '/' . $filename)) {
            $filename = $baseName . '(' . $i . ').' . $extension;
            $i++;
        }

        $file->move($destinationPath, $filename);

        return $filename;
    }

    public function portalData(Request $request)
    {
        $user = auth()->user();
        $isMR = $this->isMR($user);

        $query = Document::with(['deptTo:id,name']);

        if (!$isMR) {
            $query->where('is_active', 1);
        }

        if ($request->filled('q')) {
            $term = $request->q;
            $query->where(function ($q) use ($term) {
                $q->where('document_number', 'like', "%{$term}%")
                  ->orWhere('document_title', 'like', "%{$term}%");
            });
        }

        if ($request->filled('department_id')) {
            $query->where('dept_to', $request->department_id);
        }

        if ($request->filled('document_type')) {
            $type = strtolower(trim($request->document_type));

            if ($type === 'other') {
                $query->whereRaw("
                    TRIM(LOWER(document_type)) NOT IN (
                        'sop', 'form', 'standard', 'work instructions'
                    )
                ");
            } else {
                $query->whereRaw('TRIM(LOWER(document_type)) = ?', [$type]);
            }
        }

        $documents = $query->orderBy('document_number')->get();

        $data = $documents->map(function ($doc) {
            return [
                'id'              => $doc->id,
                'document_number' => $doc->document_number,
                'document_title'  => $doc->document_title,
                'document_type'   => $doc->document_type,
                'current_version' => $doc->current_version,
                'remark'          => $doc->remark,
                'is_active'       => (bool) $doc->is_active,
                'department'      => optional($doc->deptTo)->name,
                'department_id'   => $doc->dept_to,
                'file_url'        => $this->buildDocumentFileUrl($doc->document_type, $doc->dept_from, $doc->file_path),
            ];
        });

        return response()->json($data);
    }

    public function portalHistory($number)
    {
        $registrations = DocumentRegistration::with(['createdBy.departments', 'revision'])
            ->where('document_number', $number)
            ->where('status', 'Published')
            ->orderBy('authorized_at')
            ->get();

        if ($registrations->isEmpty()) {
            return response()->json(['document' => null, 'history' => []]);
        }

        $history = $registrations->map(function ($r) {
            $deptFromId = $r->createdBy
                ? optional($r->createdBy->departments->first())->id
                : null;

            return [
                'version'         => optional($r->revision)->revision_number ?? '00',
                'submission_type' => $r->submission_type,
                'document_type'   => $r->document_type,
                'file_name'       => $r->file_path,
                'file_url'        => $this->buildDocumentFileUrl($r->document_type, $deptFromId, $r->file_path),
                'file_4m_url'     => $r->file_4m_path
                    ? $this->buildDocumentFileUrl($r->document_type, $deptFromId, $r->file_4m_path)
                    : null,
                'created_by'      => optional($r->createdBy)->name ?? '-',
                'created_at'      => optional($r->created_at)->format('d M Y'),
                'authorized_at'   => optional($r->authorized_at)->format('d M Y'),
            ];
        })->values();

        $first = $history->first();
        $last  = $history->last();

        $document = Document::with('deptTo')->where('document_number', $number)->first();

        return response()->json([
            'document' => [
                'document_number' => $number,
                'document_title'  => optional($document)->document_title,
                'document_type'   => optional($document)->document_type,
                'department'      => optional(optional($document)->deptTo)->name,
                'is_active'       => (bool) optional($document)->is_active,
                'current_version' => optional($document)->current_version,
                'submitted_by'    => $first['created_by'],
                'submitted_at'    => $first['created_at'],
                'revised_by'      => $last['created_by'],
                'revised_at'      => $last['authorized_at'] ?? $last['created_at'],
            ],
            'history' => $history,
        ]);
    }

    public function getDocumentNumber(Request $request)
{
    $query = Document::select(
        'documents.id',
        'documents.document_number',
        'documents.document_title',
        'documents.document_type',
        'documents.current_version',
        'documents.dept_from',
        'documents.dept_to',
        'dept_from_department.name as dept_from_name'
    )->leftJoin('departments as dept_from_department', 'dept_from_department.id', '=', 'documents.dept_from');

    // =========================
    // NORMALIZE TYPE
    // =========================
    $type = strtolower(trim($request->document_type));

    // =========================
    // FILTER DOCUMENT TYPE
    // =========================
    if ($type === 'other') {

        $query->whereRaw("
            TRIM(LOWER(documents.document_type)) NOT IN (
                'sop',
                'form',
                'standard',
                'work instructions'
            )
        ");

    } else {

        $query->whereRaw(
            "TRIM(LOWER(documents.document_type)) = ?",
            [$type]
        );
    }

    // =========================
    // TAMPILKAN SEMUA DEPARTMENT
    // (dokumen bisa direvisi oleh user dari departemen lain)
    // =========================

    // =========================
    // ONLY ACTIVE
    // =========================
    $query->where('documents.is_active', 1);

    // =========================
    // ORDER
    // =========================
    $docs = $query->orderBy('documents.document_number', 'desc')->orderBy('documents.document_title')->get();

    return response()->json($docs);
}

public function confirmSocialize(Request $request, $id)
{
    DB::beginTransaction();

    try {
        $request->validate([
            'evidence' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $copy = DocumentCopy::with('registration')->findOrFail($id);

        $user = auth()->user();

        $userDeptIds = $user->departments()
            ->pluck('departments.id')
            ->toArray();

        if (!in_array($copy->department_id, $userDeptIds)) {
            abort(403);
        }

        // ✅ Wajib sudah dikonfirmasi diterima dulu sebelum sosialisasi
        if (is_null($copy->received_at)) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Dokumen harus dikonfirmasi diterima terlebih dahulu sebelum sosialisasi.',
            ], 400);
        }

        $registration = $copy->registration;

        $docType  = strtolower(str_replace(' ', '_', $registration->document_type));
        $deptFrom = $registration->department_id ?? 0;

        $filename = null;

        if ($file = $request->file('evidence')) {
            $destinationPath = "/home/abimany3/public_html/documents/{$docType}/{$deptFrom}";

            if (!file_exists($destinationPath)) {
                mkdir($destinationPath, 0777, true);
            }

            $extension = strtolower($file->getClientOriginalExtension());

            $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $originalName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $originalName);
            $originalName = preg_replace('/_+/', '_', $originalName);
            $originalName = trim($originalName, '_');

            $baseName = $registration->document_number . '_evidence_' . $originalName;
            $filename = $baseName . '.' . $extension;

            $i = 1;
            while (file_exists($destinationPath . '/' . $filename)) {
                $filename = $baseName . '(' . $i . ').' . $extension;
                $i++;
            }

            $file->move($destinationPath, $filename);
        }

        $updated = DocumentCopy::where('id', $id)
            ->whereNull('socialization_date')
            ->update([
                'socialization_date' => now(),
                'socialized_by'      => $user->id,
                'evidence_path'      => $filename,
            ]);

        if (!$updated) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Dokumen sudah dikonfirmasi oleh user lain.',
            ], 400);
        }

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Konfirmasi sosialisasi dokumen berhasil.',
        ]);

    } catch (\Exception $e) {
        DB::rollBack();

        return response()->json([
            'success' => false,
            'message' => 'Server error',
            'error'   => $e->getMessage(),
        ], 500);
    }
}

public function confirmTaken(Request $request, $id)
{
    DB::beginTransaction();

    try {
        $request->validate([
            'taken_evidence' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $copy = DocumentCopy::with('registration')->findOrFail($id);
        $user = auth()->user();

        $userDeptIds = $user->departments()->pluck('departments.id')->toArray();

        if (!in_array($copy->department_id, $userDeptIds)) {
            abort(403);
        }

        if (is_null($copy->received_at)) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Dokumen belum pernah dikonfirmasi diterima, tidak bisa ditarik.',
            ], 400);
        }

        $registration = $copy->registration;
        $docType  = strtolower(str_replace(' ', '_', $registration->document_type));
        $deptFrom = $registration->department_id ?? 0;

        $destinationPath = "/home/abimany3/public_html/documents/{$docType}/{$deptFrom}/taken";

        if (!file_exists($destinationPath)) {
            mkdir($destinationPath, 0777, true);
        }

        $file = $request->file('taken_evidence');
        $extension = strtolower($file->getClientOriginalExtension());

        $baseName = $registration->document_number . '_taken_evidence';
        $filename = $baseName . '.' . $extension;

        $i = 1;
        while (file_exists($destinationPath . '/' . $filename)) {
            $filename = $baseName . '(' . $i . ').' . $extension;
            $i++;
        }

        $file->move($destinationPath, $filename);

        $updated = DocumentCopy::where('id', $id)
            ->where('copies_taken', false)
            ->update([
                'copies_taken'      => true,
                'copies_taken_from' => $user->id,
                'copies_taken_at'   => now(),
                'taken_evidence'    => $filename,
            ]);

        if (!$updated) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Dokumen sudah dikonfirmasi ditarik oleh user lain.',
            ], 400);
        }

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Konfirmasi penarikan dokumen berhasil.',
        ]);

    } catch (\Exception $e) {
        DB::rollBack();

        return response()->json([
            'success' => false,
            'message' => 'Server error',
            'error'   => $e->getMessage(),
        ], 500);
    }
}


    public function getLastDocumentNumber(Request $request)
{
    $userId = auth()->id();
    $departmentId = User::find($userId)->departments()->first()->id ?? null;

    if (!$departmentId) {
        return response()->json(['last' => null]);
    }

    $userIds = User::whereHas('departments', function ($q) use ($departmentId) {
        $q->where('departments.id', $departmentId);
    })->pluck('id');

    $lastDocument = Document::where('document_type', $request->document_type)
    ->whereHas('revisions', function ($q) use ($userIds) {
        $q->whereIn('created_by', $userIds);
    })
    ->with(['revisions' => function ($q) use ($userIds) {
        $q->whereIn('created_by', $userIds)
          ->orderByDesc('created_at') // urut berdasarkan revisi terbaru dari department
          ->limit(1);
    }])
    ->get()
    ->sortByDesc(function($doc) {
        return optional($doc->revisions->first())->created_at ?? $doc->created_at;
    })
    ->first();


if ($lastDocument) {
    $lastRevision = $lastDocument->revisions->first();
    $result = [
        'document_number' => $lastDocument->document_number,
        'version'         => optional($lastRevision)->version ?? $lastDocument->current_version,
        'created_by'      => optional($lastRevision)->created_by ?? $lastDocument->created_by,
    ];
} else {
    $result = null;
}

return response()->json(['last' => $result]);


}

 public function data(Request $request)
{

    $user = auth()->user();
    $userDepartments = $user->departments->pluck('name')->toArray();
    $userRoles = $user->roles->pluck('name');

   $query = DocumentRegistration::query();

// =========================
// CEK ROLE MR
// =========================
$isMR = $user->departments()
    ->where('name', 'Management Representative')
    ->exists();

// =========================
// FILTER (NON-MR SAJA)
// =========================
if (!$isMR) {

    $rawDeptIds = $user->departments->pluck('id');

    $departmentIds = collect($rawDeptIds)
        ->flatMap(fn($deptId) => $this->resolveDepartmentGroup($deptId))
        ->unique();

    $query->where(function ($q) use ($departmentIds) {

        // Target/approval department dokumen
        $q->orWhereIn('department_id', $departmentIds)
          // Department dari user yang membuat/merevisi dokumen
          // (dokumen bisa direvisi oleh user dari departemen lain,
          // jadi harus tetap muncul di dashboard departemen tersebut)
          ->orWhereHas('createdBy.departments', function ($q2) use ($departmentIds) {
              $q2->whereIn('departments.id', $departmentIds);
          });

    });
}
// Obsolete tidak wajib upload file, tetap harus tampil untuk di-authorize MR
$query->where(function ($q) {
    $q->where('submission_type', 'Obsolete')
      ->orWhere(fn($q2) => $q2->whereNotNull('file_path')->where('file_path', '!=', ''));
});

// =========================
// ORDER TERBARU
// =========================
$query->orderByDesc('created_at');

  // Filter document_number
if ($request->document_number) {
    $query->where('document_number', 'like', '%' . $request->document_number . '%');
}

// Filter status di master documents
if ($request->filled('status')) {
    $query->where('status', $request->status);
}

if ($request->filled('dept_from')) {

    $deptIds = collect($this->resolveDepartmentGroup($request->dept_from));

    $query->whereIn('created_by', function ($q) use ($deptIds) {
        $q->select('user_id')
          ->from('department_user')
          ->whereIn('department_id', $deptIds);
    });
}

if ($request->filled('dept_to')) {

    $deptIds = collect($this->resolveDepartmentGroup($request->dept_to))
        ->map(fn($id) => (int) $id)
        ->unique();

    $query->whereIn('department_id', $deptIds);
}

if ($request->filled('document_type')) {

    $type = strtolower(trim($request->document_type));

    if ($type === 'other') {

        $query->whereRaw("
            TRIM(LOWER(document_type)) NOT IN (
                'sop',
                'form',
                'standard',
                'work instructions'
            )
        ");

    } else {

        $query->whereRaw(
            "TRIM(LOWER(document_type)) = ?",
            [$type]
        );
    }
}

// Filter status di master documents
if ($request->filled('submission_type')) {
    $query->where('submission_type', $request->submission_type);
}

if ($request->filled('registration_date')) {

    $dates = explode(' to ', $request->registration_date);

    if (count($dates) === 2) {
        $start = trim($dates[0]);
        $end   = trim($dates[1]);

        $query->whereDate('created_at', '>=', $start)
              ->whereDate('created_at', '<=', $end);
    }
}

    

    return DataTables::of($query)
  ->addColumn('action', function ($row) {
    $id = $row->id;
    $user = Auth::user();
    $dropdownId = 'dropdown-' . $id;
    $detail_url = route('mr.doc.detail', ['id' => $row->id]); // ✅ Diganti $ticket jadi $row
    $edit_url = route('mr.doc.edit', ['id' => $row->id]); // ✅ Diganti $ticket jadi $row
    $approve_url = route('mr.doc.approve', ['id' => $row->id]); // ✅ Diganti $ticket jadi $row
     $pdf_url = route('mr.doc.pdf', ['id' => $row->id]); 
    $isOwner = $row->created_by == Auth::id();
  $rawDeptIds = $user->departments->pluck('id')->toArray();

$departmentIds = collect($rawDeptIds)
    ->flatMap(fn($deptId) => $this->resolveDepartmentGroup($deptId))
    ->unique();

$isSPVTarget =
    $departmentIds->contains($row->department_id)
    && $user->roles->pluck('name')->intersect([
        'Supervisor Special Access',
        'Manager Special Access'
    ])->isNotEmpty();
     $isMR = $user->departments()
    ->where('name', 'Management Representative')
    ->exists();

    $actionButtons = '
    <div class="relative inline-block text-left">
      <button type="button"
        data-dropdown-id="' . $dropdownId . '"
        onclick="toggleDropdown(\'' . $dropdownId . '\', event)"
        class="inline-flex justify-center w-full rounded-md shadow-sm px-2 py-1 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none">
        <i data-feather="align-justify"></i>
      </button>
      <div id="' . $dropdownId . '" class="dropdown-menu hidden absolute right-0 mt-2 z-50 w-40 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 text-sm text-gray-700">';

$actionButtons .= '
            <a href="'. $detail_url .'" class="block px-4 py-2 hover:bg-gray-100">
                <i data-feather="eye" class="w-4 h-4 inline mr-2"></i>Detail
            </a>';

if ($isOwner && $row->status == 'Submitted') {
        $actionButtons .= '
            <a href="'. $edit_url .'" class="block px-4 py-2 hover:bg-gray-100">
                <i data-feather="edit" class="w-4 h-4 inline mr-2"></i>Edit
            </a>
            <button onclick="confirmDelete(' . $row->id . ')" 
                class="w-full text-left text-red-600 px-4 py-2 hover:bg-red-500 hover:text-white">
                <i data-feather="trash-2" class="w-4 h-4 inline mr-2"></i>Delete
            </button>
            ';
}

if ($isOwner && in_array($row->status, ['Returned by SPV', 'Returned by MR'])) {
    $actionButtons .= '
        <a href="'. $detail_url .'" class="block px-4 py-2 hover:bg-gray-100">
            <i data-feather="rotate-ccw" class="w-4 h-4 inline mr-2"></i>Resubmit
        </a>
    ';
}

if ($isSPVTarget && in_array($row->status, ['Submitted', 'Resubmitted'])) {
        $actionButtons .= '
            <button onclick="approveDOC(' . $id . ')" class="w-full text-left px-4 py-2 text-green-600 hover:bg-green-600 hover:text-white">
                <i data-feather="check-circle" class="w-4 h-4 inline mr-2"></i>Approve
            </button>
            <button onclick="openReturnModal(' . $row->id . ')" 
                class="w-full text-left text-amber-600 px-4 py-2 hover:bg-amber-500 hover:text-white">
                <i data-feather="rotate-ccw" class="w-4 h-4 inline mr-2"></i>Return
            </button>
            ';
}

if ($isMR && $row->status == 'Approved') {
        $actionButtons .= '
           <a href="'. $detail_url .'" class="w-full block text-left px-4 py-2 text-green-600 hover:bg-green-600 hover:text-white">
                <i data-feather="check-circle" class="w-4 h-4 inline mr-2"></i>Authorized
            </a>
            <a href="' . $detail_url . '" 
                class="w-full block text-left text-amber-600 px-4 py-2 hover:bg-amber-500 hover:text-white">
                <i data-feather="rotate-ccw" class="w-4 h-4 inline mr-2"></i>Return
            </a>
            <button onclick="rejectDOC(' . $row->id . ')" 
                class="w-full text-left text-red-600 px-4 py-2 hover:bg-red-500 hover:text-white">
                <i data-feather="trash-2" class="w-4 h-4 inline mr-2"></i>Reject
            </button>
            ';
}

if ($row->status == 'Published') {
      $actionButtons .='
             <a href="'. $pdf_url .'" class="block px-4 py-2 hover:bg-gray-100">
                <i data-feather="file-text" class="w-4 h-4 inline mr-2"></i>Generate PDF
            </a>
            ';
}

$actionButtons .= '</div></div></div>';

    return $actionButtons;
})

->addColumn('department_id', function ($row) {
    return $row->department->name
        ?? '-';
})

->addColumn('department', function ($row) {
    return $row->createdBy->departments->first()?->name
        ?? '-';
})

->addColumn('created_by', function ($row) {
    return $row->createdBy->name
        ?? '-';
})

->addColumn('version', function ($row) {
    return $row->revision->revision_number
        ?? '0';
})

->editColumn('approved_by', function ($row) {
    return $row->approvedBy->name
        ?? '-';
})

->editColumn('authorized_by', function ($row) {
    return $row->authorizedBy->name
        ?? '-';
})

->editColumn('created_at', function ($row) {
    return $row->created_at
        ?? '-';
})

->editColumn('approved_at', function ($row) {
    return $row->approved_at
        ?? '-';
})

->editColumn('authorized_at', function ($row) {
    return $row->authorized_at
        ?? '-';
})

->addColumn('document', function ($row) {

    // =========================
    // NORMALIZE DOC TYPE (dipakai hanya kalau file ada)
    // =========================
    $extension = $row->file_path
        ? strtolower(pathinfo($row->file_path, PATHINFO_EXTENSION))
        : null;

    $icon = match ($extension) {
        'pdf'         => '<i class="fas fa-file-pdf text-red-500 text-xl"></i>',
        'doc', 'docx' => '<i class="fas fa-file-word text-blue-500 text-xl"></i>',
        'xls', 'xlsx' => '<i class="fas fa-file-excel text-green-500 text-xl"></i>',
        default       => '<i class="fas fa-file text-gray-300 text-xl"></i>',
    };

    $content = '
        <div class="w-10 h-10 flex items-center justify-center rounded-lg bg-gray-50 shadow-sm flex-shrink-0">
            ' . $icon . '
        </div>

        <div class="flex flex-col justify-center min-w-0">
            <span class="text-sm font-semibold text-gray-800 truncate">
                ' . e($row->document_number) . '
            </span>

            <span class="text-xs text-gray-500 truncate">
                ' . e($row->document_title) . '
            </span>
        </div>
    ';

    // =========================
    // KALAU FILE TIDAK ADA -> tampilkan tanpa link, non-downloadable
    // =========================
    if (!$row->file_path) {
        return '
            <div class="flex items-center gap-3 p-3 rounded-xl opacity-60 cursor-not-allowed" 
                 title="File belum tersedia">
                ' . $content . '
            </div>
        ';
    }

    // =========================
    // AMBIL DEPT DARI USER PEMBUAT
    // =========================
    $docType  = strtolower(str_replace(' ', '_', trim($row->document_type)));
    $deptFrom = optional($row->createdBy->departments->first())->id;

    // fallback: file ada tapi dept gak ketemu -> tetap non-downloadable
    if (!$deptFrom) {
        return '
            <div class="flex items-center gap-3 p-3 rounded-xl opacity-60 cursor-not-allowed" 
                 title="File belum tersedia">
                ' . $content . '
            </div>
        ';
    }

    // =========================
    // BUILD FILE URL (kalau file & dept lengkap)
    // =========================
    $relativePath = "documents/{$docType}/{$deptFrom}/{$row->file_path}";
    $fileUrl = url($relativePath);
    $downloadName = $row->file_path;

    return '
        <a href="' . $fileUrl . '" download="' . e($downloadName) . '" 
           class="flex items-center gap-3 p-3 rounded-xl hover:bg-blue-50 transition group">
            ' . $content . '
        </a>
    ';
})

->editColumn('document_type', function ($row) {

    $document_type = $row->document_type ?? 'Unknown';

    $commonClasses = 'inline-block w-28 text-center text-xs border font-medium p-1 rounded-xl uppercase';

    return match ($document_type) {

        'SOP' => '<span class="bg-blue-50 border-blue-200 text-blue-700 ' . $commonClasses . '">SOP</span>',

        'Standard' => '<span class="bg-purple-50 border-purple-200 text-purple-700 ' . $commonClasses . '">Standard</span>',

        'Work Instructions' => '<span class="bg-yellow-50 border-yellow-200 text-yellow-700 ' . $commonClasses . '">Work Instructions</span>',

        'Form' => '<span class="bg-green-50 border-green-200 text-green-700 ' . $commonClasses . '">Form</span>',

        default => '<span class="bg-gray-100 border-gray-200 text-gray-600 ' . $commonClasses . '">' . e($document_type) . '</span>',
    };
})


->editColumn('submission_type', function ($row) {
    $commonClasses = 'inline-block text-center text-xs font-semibold p-1 rounded-lg';

    if ($row->submission_type === 'New Release') {
        return '<span class="text-green-600 ' . $commonClasses . '">New Release</span>';
    } elseif ($row->submission_type === 'Revision') {
        return '<span class="text-yellow-600 ' . $commonClasses . '">Revision</span>';
    } elseif ($row->submission_type === 'Obsolete') {
        return '<span class="text-red-600 ' . $commonClasses . '">Obsolete</span>';
    } else {
        return '<span class="text-gray-600 ' . $commonClasses . '">' . ($row->submission_type ?? '-') . '</span>';
    }
})

->editColumn('status', function ($row) {
    $status = $row->status ?? 'Submitted'; // fallback Draft kalau null

    $commonClasses = 'inline-block w-28 text-center text-gray-100 text-xs font-medium p-1 rounded-xl';

    return match ($status) {
        'Submitted'            => '<span class="bg-gray-500 '   . $commonClasses . '">Submitted</span>',
        'Approved'             => '<span class="bg-yellow-500 ' . $commonClasses . '">Approved</span>',
        'Returned by SPV'      => '<span class="bg-orange-500 ' . $commonClasses . '">Returned by SPV</span>',
        'Under Review'         => '<span class="bg-teal-500 ' . $commonClasses . '">Under Review</span>',
        'Published'            => '<span class="bg-green-500 '  . $commonClasses . '">Published</span>',
        'Resubmitted'          => '<span class="bg-blue-500 '   . $commonClasses . '">Resubmitted</span>',
        'Returned by MR' => '<span class="bg-purple-500 ' . $commonClasses . '">Returned by MR</span>',
        'Rejected'             => '<span class="bg-red-500 '    . $commonClasses . '">Rejected</span>',
        default                => '<span class="bg-gray-400 '   . $commonClasses . '">Unknown</span>',
    };
})

        ->rawColumns(['action','document','submission_type', 'status', 'department', 'version','document_type'])
        ->make(true);
}

    public function store(Request $request)
    {
        DB::beginTransaction();

        try {

            // =========================
            // 1. NORMALIZE BOOLEAN
            // =========================
        $need4m = $request->boolean('need_4m');

            // =========================
            // 2. VALIDATION
            // =========================
            $validator = \Validator::make($request->all(), [
                'department_id'   => 'required',
                'document_type'   => 'required',
                'submission_type' => 'required',
                'document_title'  => 'required',
               'file_path'       => $request->submission_type === 'Obsolete'
    ? 'nullable|file|max:10240'
    : 'required|file|max:10240',
'need_4m'         => 'required|boolean',
'file_4m_path'    => ($need4m && $request->submission_type !== 'Obsolete')
    ? 'required|file|max:10240'
    : 'nullable|file|max:10240',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Validation error',
                    'errors'  => $validator->errors()
                ], 422);
            }

            $isOther = !in_array($request->document_type, ['Form', 'Work Instructions', 'Standard', 'SOP']);
            if (!$request->document_number && !$isOther) {
                DB::rollBack();
                return response()->json(['status' => false, 'message' => 'Document number is required.'], 422);
            }

            if ($err = $this->validateDocumentNumber($request->document_number, $request->submission_type, null, $request->document_title)) {
    DB::rollBack();
    return response()->json(['status' => false, 'message' => $err], 422);
}

            // =========================
            // 3. MAPPING TYPE
            // =========================
            $typeMap = [
                'Form' => 'FM',
                'Work Instructions' => 'IK',
                'Standard' => 'STD',
                'SOP' => 'SOP',
            ];

            $code = $typeMap[$request->document_type] ?? 'OTH';

            // =========================
            // 4. GENERATE REG NUMBER
            // =========================
            $year = date('Y');

            $last = DocumentRegistration::whereYear('created_at', $year)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $next = 1;

            if ($last) {
                preg_match('/REG'.$year.'(\d{5})/', $last->registration_number, $match);
                $next = isset($match[1]) ? ((int)$match[1] + 1) : 1;
            }

            $running = str_pad($next, 5, '0', STR_PAD_LEFT);
            $registrationNumber = "REG{$year}{$running}{$code}";

            // =========================
            // 5. UPLOAD FILE
            // =========================
        $user = auth()->user();
$deptFrom = $user->departments->first()->id ?? 0;

$fileName = null;
if ($request->hasFile('file_path')) {
    $fileName = $this->storeDocumentFile(
        $request->file('file_path'),
        $request->document_type,
        $deptFrom,
        $request->document_number,
        $request->document_title
    );
}

$file4mName = null;
if ($need4m && $request->hasFile('file_4m_path')) {
    $file4mName = $this->storeDocumentFile(
        $request->file('file_4m_path'),
        $request->document_type,
        $deptFrom,
        $request->document_number,
        $request->document_title . '_4M'
    );
}

            // Obsolete tanpa upload: pakai file dokumen aktif saat ini
            // (kolom file_path NOT NULL & publish menimpa file_path master document)
            if ($request->submission_type === 'Obsolete' && !$fileName) {
                $current = $this->byNumberOrTitle(Document::class, $request->document_number, $request->document_title)->first();
                $fileName   = $current->file_path ?? null;
                $file4mName = $file4mName ?: ($current->file_4m_path ?? null);
            }

            // =========================
            // 7. INSERT
            // =========================
            $registration = DocumentRegistration::create([
                'registration_number' => $registrationNumber,
                'department_id'       => $request->department_id,
                'document_number'     => $request->document_number,
                'document_type'       => $request->document_type,
                'submission_type'     => $request->submission_type,
                'document_title'      => $request->document_title,
                'reason'              => $request->reason,
                'need_4m'             => $need4m,
                'file_path'           => $fileName,
                'file_4m_path'        => $file4mName,
                'created_by'          => auth()->id(),
                'status'              => 'Submitted',
            ]);

            // =========================
            // 8. REVISION
            // =========================
            if (in_array($request->submission_type, ['Revision', 'Obsolete'])) {
                DocumentRevision::create([
                    'registration_id' => $registration->id,
                    'revision_number' => $request->revision_number,
                    'file_path'       => $fileName,
                    'file_4m_path'    => $file4mName,
                    'before_change'   => $request->before_change,
                    'after_change'    => $request->after_change,
                ]);
            }

           // =========================
// 9. SHARE DEPT
// =========================
if ($request->has('share_dept')) {
    foreach ($request->share_dept as $i => $deptId) {

        $qty  = $request->share_qty[$i] ?? 0;
        $size = $request->share_size[$i] ?? 'A4';

        if (!empty($deptId) && $qty > 0) {
            DocumentCopy::create([
                'registration_id' => $registration->id,
                'department_id'   => $deptId,
                'qty'             => $qty,
                'size'            => $size,
            ]);
        }
    }
}

            DB::commit();

         /*
|--------------------------------------------------------------------------
| Notification to SPV / Manager of Approval Department
|--------------------------------------------------------------------------
*/

$webPush = new WebPush([
    'VAPID' => [
        'subject' => 'mailto:it2@asnusantara.co.id',
        'publicKey' => env('VAPID_PUBLIC_KEY'),
        'privateKey' => env('VAPID_PRIVATE_KEY'),
    ],
    'automaticPadding' => true
]);

$targetUsers = User::with(['roles', 'departments'])
    ->get()
    ->filter(function ($user) use ($registration) {

        $departmentIds = $user->departments->pluck('id');

        $isSPVTarget =
            $departmentIds->contains($registration->department_id)
            && $user->roles->pluck('name')->intersect([
                'Supervisor Special Access',
                'Manager Special Access'
            ])->isNotEmpty();

        return $isSPVTarget;
    });

foreach ($targetUsers as $targetUser) {

    $subscriptions = DB::table('subscriptions')
        ->where('user_id', $targetUser->id)
        ->get();

    if ($subscriptions->isEmpty()) {
        continue;
    }

    foreach ($subscriptions as $subRow) {

        $subData = json_decode($subRow->subscription, true);

        if (!$subData) {
            continue;
        }

        $sub = Subscription::create($subData);

        $webPush->sendOneNotification(
            $sub,
            json_encode([
                'title' => '📄 Document Approval Required | Abimanyu Live',
                'body'  => "Dokumen {$registration->document_number} membutuhkan approval Anda.",
                'url'   => url("/mr/doc/{$registration->id}/detail")
            ])
        );
    }
}

$webPush->flush();

            return response()->json([
                'success' => true,
                'message' => 'Document successfully registered!',
                'data' => [
                    'id' => $registration->id,
                    'registration_number' => $registrationNumber
                ]
            ]);

        } catch (\Exception $e) {

            DB::rollBack();

            return response()->json([
                'status' => false,
                'message' => 'Server error',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

public function update(Request $request, $id)
{
    DB::beginTransaction();

    try {

        $doc = DocumentRegistration::findOrFail($id);

        // =========================
        // 1. NORMALIZE
        // =========================
       $need4m     = $request->boolean('need_4m');
$isResubmit = $request->is_resubmit == 1;

        // =========================
        // 2. VALIDATION
        // =========================
        $validator = \Validator::make($request->all(), [
            'department_id'   => 'required',
            'document_type'   => 'required',
            'submission_type' => 'required',
            'document_title'  => 'required',
            'file_path'       => 'nullable|file|max:5120',
            'need_4m'         => 'required|in:0,1',
            'file_4m_path'    => $need4m
                ? 'nullable|file|max:5120'
                : 'nullable|file|max:5120',
            'is_resubmit'     => 'nullable|in:0,1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        if ($err = $this->validateDocumentNumber($request->document_number, $request->submission_type, $doc->id, $request->document_title)) {
    DB::rollBack();
    return response()->json(['status' => false, 'message' => $err], 422);
}

        // =========================
        // 3. FILE UPDATE
        // (pakai storeDocumentFile() yang sama dengan store(), biar nama
        // file & lokasinya konsisten dengan yang dipakai link download)
        // =========================
        $deptFrom = auth()->user()->departments->first()->id ?? 0;

        if ($request->hasFile('file_path')) {
            $doc->file_path = $this->storeDocumentFile(
                $request->file('file_path'),
                $request->document_type,
                $deptFrom,
                $request->document_number,
                $request->document_title
            );
        }

        if ($need4m && $request->hasFile('file_4m_path')) {
            $doc->file_4m_path = $this->storeDocumentFile(
                $request->file('file_4m_path'),
                $request->document_type,
                $deptFrom,
                $request->document_number,
                $request->document_title . '_4M'
            );
        }

        if (!$need4m) {
            $doc->file_4m_path = null;
        }

        // =========================
        // 5. UPDATE DATA
        // =========================
        $doc->update([
            'department_id'   => $request->department_id,
            'document_number' => $request->document_number,
            'document_type'   => $request->document_type,
            'submission_type' => $request->submission_type,
            'document_title'  => $request->document_title,
            'reason'          => $request->reason,
            'need_4m'         => $need4m,
            // ❌ status TIDAK DIUBAH
        ]);

        if ($isResubmit && in_array($doc->status, ['Returned by SPV', 'Returned by MR'])) {

        $doc->status = 'Resubmitted';

        $doc->save();
        }

      // =========================
// 6. REFRESH COPY
// =========================
DocumentCopy::where('registration_id', $doc->id)->delete();

if ($request->has('share_dept')) {
    foreach ($request->share_dept as $i => $deptId) {

        $qty  = $request->share_qty[$i] ?? 0;
        $size = $request->share_size[$i] ?? 'A4';

        if ($deptId && $qty > 0) {
            DocumentCopy::create([
                'registration_id' => $doc->id,
                'department_id'   => $deptId,
                'qty'             => $qty,
                'size'            => $size,
            ]);
        }
    }
}

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Document updated successfully'
        ]);

    } catch (\Exception $e) {

        DB::rollBack();

        return response()->json([
            'success' => false,
            'message' => 'Update failed',
            'error'   => $e->getMessage()
        ], 500);
    }
}

public function resubmit(Request $request, $id)
{
    DB::beginTransaction();

    try {

        $doc = DocumentRegistration::findOrFail($id);

      $result = $this->update($request, $id);
if ($result->getStatusCode() !== 200) {
    DB::rollBack();
    return $result;
}

        // reload fresh data
        $doc->refresh();

        // =========================
        // UPDATE STATUS
        // =========================
        $doc->status = 'Resubmitted';
        $doc->save();

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Document resubmitted successfully'
        ]);

    } catch (\Exception $e) {

        DB::rollBack();

        return response()->json([
            'success' => false,
            'message' => 'Resubmit failed',
            'error'   => $e->getMessage()
        ], 500);
    }
}




public function storeRevision(Request $request, $id)
{
    $doc = Document::findOrFail($id);

    if (!$doc->is_active) {
    return response()->json(['success' => false, 'message' => 'Dokumen sudah obsolete.'], 422);
}

    $request->validate([
        'file' => 'nullable|file|mimes:pdf,xlsx,doc,docx|max:5120',
        '4m' => 'nullable|file|mimes:pdf,xlsx,doc,docx|max:5120',
        'reason_revision' => 'required|string|max:1000',
        'copies.*.department_id' => 'required|exists:departments,id',
        'copies.*.qty' => 'required|integer|min:1',
    ]);

    // Hitung version baru otomatis
    $lastVersion = $doc->current_version ?? '00';
    $newVersionInt = intval($lastVersion) + 1;
    $newVersion = str_pad($newVersionInt, 2, '0', STR_PAD_LEFT);

    // Update master document
    $doc->status = 'Revision';
    $doc->current_version = $newVersion;
    $doc->save();

    $docNumber = $doc->document_number;

   // Upload file utama
$filePath = $request->hasFile('file')
    ? $request->file('file')->storeAs(
        'documents',
        $docNumber . '-' . $newVersion . '.' . $request->file('file')->getClientOriginalExtension(),
        'public'
    )
    : null;

    // Upload file 4M
$file4MPath = $request->hasFile('4m')
    ? $request->file('4m')->storeAs(
        'documents/4m',
        $docNumber . '_' . $newVersion . '_4M.' . $request->file('4m')->getClientOriginalExtension(),
        'public'
    )
    : null;

    // Buat revisi baru
    $revision = $doc->revisions()->create([
        'version' => $newVersion,
        'file' => $filePath,
        'file_4m' => $file4MPath,
        'remark' => 'Revision',
        'reason_revision' => $request->reason_revision,
        'created_by' => auth()->id(),
    ]);

    // Simpan copies jika ada
    if ($request->has('copies')) {
        foreach ($request->copies as $copy) {
            $revision->copies()->create([
                'document_id'   => $doc->id,   // simpan document_id juga
                'department_id' => $copy['department_id'],
                'qty' => $copy['qty'],
            ]);
        }
    }

    return response()->json([
        'success' => true,
        'message' => 'Revision created successfully.',
        'revision_id' => $revision->id,
        'version' => $newVersion,
    ]);
}


public function getCopies($document_id)
{
    $copies = DB::table('document_copies as dc')
        ->where('dc.document_id', $document_id)
        ->whereNull('dc.date') // hanya ambil yang date masih null
        ->select(
            'dc.id',
            'dc.department_name', // ambil nama department
            'dc.qty',
            'dc.date'
        )
        ->get();

    return response()->json($copies);
}


public function saveSocialize(Request $request)
{
    $dates = $request->input('dates', []);
    $documentId = $request->input('document_id');
    $photos = $request->file('photos', []);

    DB::beginTransaction();
    try {
        foreach ($dates as $id => $date) {
            $updateData = [
                'date' => $date,
                'socialized_by' => auth()->id(),
                'updated_at' => now()
            ];

            if (isset($photos[$id])) {
                $file = $photos[$id];

                // Buat nama file unik: socialize_{id}_{timestamp}.{ext}
                $extension = $file->getClientOriginalExtension();
                $filename = 'socialize_' . $id . '_' . time() . '.' . $extension;

                $destination = '/home/abimany3/public_html/socialized';
                if (!file_exists($destination)) {
                    mkdir($destination, 0775, true);
                }

                $file->move($destination, $filename);

                // Simpan hanya filename (dengan ekstensi) di tabel
                $updateData['photo'] = $filename;
            }

            DB::table('document_copies')->where('id', $id)->update($updateData);
        }

        // Update status dokumen
        $totalCopies = DB::table('document_copies')->where('document_id', $documentId)->count();
        $filledCopies = DB::table('document_copies')
            ->where('document_id', $documentId)
            ->whereNotNull('date')
            ->count();

        $status = $filledCopies < $totalCopies ? 'Partially Socialized' : 'Closed';

        DB::table('documents')->where('id', $documentId)->update([
            'status' => $status,
            'updated_at' => now()
        ]);

        DB::commit();

        return response()->json(['success' => true, 'status' => $status]);

    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
}




public function approve($id)
{
    $doc = DocumentRegistration::findOrFail($id);

    // 1️⃣ Update status di tabel documents
    $doc->status = 'Approved';
    $doc->approved_by = auth()->id();
    $doc->approved_at = now();
    $doc->save();

    return response()->json([
        'success' => true,
        'message' => 'Document Registration sucesfully Approved.',
    ]);
}


public function reject(Request $request, $id)
{
    $request->validate([
        'rejected_reason' => 'required|string|max:1000'
    ]);

    $doc = DocumentRegistration::findOrFail($id);
    $doc->status = 'Rejected';
    $doc->rejected_reason = $request->input('rejected_reason', 'No reason provided.');
    $doc->rejected_by = auth()->id();
    $doc->rejected_at = now();
    $doc->save();

     return response()->json([
        'success' => true,
        'message' => 'Document rejected successfully.',
        'document_number' => $doc->document_number
    ]);
}

public function returnDocument(Request $request, $id)
{
    $request->validate([
        'note' => 'required|string',
        'role' => 'required|in:spv,mr'
    ]);

    $doc = DocumentRegistration::findOrFail($id);

    DB::beginTransaction();

    try {

        // simpan log
        DocumentNote::create([
            'user_id'         => auth()->id(),
            'registration_id' => $doc->id,
            'note'            => $request->note,
            'role'            => $request->role,
        ]);

        // update status dinamis
        $doc->status = $request->role === 'spv'
            ? 'Returned by SPV'
            : 'Returned by MR';

        $doc->save();

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Document berhasil di-return',
            
        ]);

    } catch (\Exception $e) {
        DB::rollBack();

        return response()->json([
            'success' => false,
            'message' => 'Gagal return document',
             'error'   => $e->getMessage() // 🔥 INI PENTING
        ], 500);
    }
}

public function obsolete(Request $request, $id)
{
    $request->validate([
        'obsolete_reason' => 'required|string|max:1000'
    ]);

    $doc = Document::findOrFail($id);
    $doc->status = 'Obsolete';
    $doc->save();

     $latestRevision = $doc->revisions()->latest('created_at')->first();

    if ($latestRevision) {
        $latestRevision->remark = 'Obsolete';
        $latestRevision->created_by = auth()->id();
        $latestRevision->created_at = now();
        $latestRevision->save();
    } else {
        // Jika belum ada revisi sama sekali
        $doc->revisions()->create([
            'created_by' => auth()->id(),
            'created_at' => now(),
        ]);
    }


     return response()->json([
        'success' => true,
        'message' => 'Document obsolete successfully.',
        'document_number' => $doc->document_number
    ]);
}

public function review($id)
{
    $doc = Document::findOrFail($id);
    // Update latest revision
    $doc->status = 'Under Review';
    $doc->save();
 $latestRevision = $doc->revisions()->latest('created_at')->first();

    if ($latestRevision) {
        $latestRevision->review_by = auth()->id();
        $latestRevision->review_at = now();
        $latestRevision->save();
    } else {
        // Jika belum ada revisi sama sekali
        $doc->revisions()->create([
            'review_by' => auth()->id(),
            'review_at' => now(),
        ]);
    }

     // Ambil semua subscription dari user yang ditargetkan
$subscriptions = DB::table('subscriptions')
    ->where('user_id', $doc->created_by)
    ->get();

$webPush = new WebPush([
    'VAPID' => [
        'subject' => 'mailto:it2@asnusantara.co.id',
        'publicKey' => env('VAPID_PUBLIC_KEY'),
        'privateKey' => env('VAPID_PRIVATE_KEY'),
    ],
    'automaticPadding' => true
]);

foreach ($subscriptions as $subRow) {
    $subData = json_decode($subRow->subscription, true);

    if (!$subData) continue; // skip jika subscription tidak valid

    $sub = Subscription::create($subData);

    $reviewName = $doc->review->name ?? 'User'; // fallback jika null

    $webPush->sendOneNotification($sub, json_encode([
        'title' => '📑 Dokumen Sedang Direview | Abimanyu Live',
        'body'  => "Dokumen Anda Dengan Nomor {$doc->document_number} sedang direview oleh {$reviewName}",
        'url'   => url("/mr/document/{$doc->id}/detail")
    ]));
}

// Kirim semua notifikasi
$webPush->flush();

    return response()->json([
        'success' => true,
        'message' => 'Document set to be Under Review.',
        'document_number' => $doc->document_number
    ]);
}

public function authorized($id)
{

    DB::beginTransaction();

    try {

        $doc = DocumentRegistration::findOrFail($id);

        // =========================
        // 1. UPDATE REGISTRATION
        // =========================
        $doc->update([
            'status'        => 'Published',
            'authorized_by' => auth()->id(),
            'authorized_at' => now(),
        ]);

        // =========================
        // 2. AMBIL REVISION NUMBER
        // =========================
        $revision = DocumentRevision::where('registration_id', $doc->id)
            ->latest()
            ->first();

        $revisionNumber = $revision->revision_number ?? 0;

        $submissionType = $doc->submission_type;

        // =========================
        // 3. REMARK
        // =========================
        $remark = match ($submissionType) {
            'New Release' => 'New Release',
            'Revision'    => 'Revision',
            'Obsolete'    => 'Obsolete',
            default       => '-',
        };

        // =========================
        // 4. AMBIL DEPARTMENT USER
        // =========================
        $user = User::with('departments')->find($doc->created_by);
        $deptFrom = optional($user->departments->first())->id;

        // =========================
        // 5. CHECK DOCUMENT EXIST
        // =========================
        $document = $this->byNumberOrTitle(Document::class, $doc->document_number, $doc->document_title)
            ->lockForUpdate()
            ->first();

         // ===== GUARD OBSOLETE =====
if ($document && !$document->is_active && $submissionType !== 'Obsolete') {
    throw new \Exception('Dokumen sudah obsolete, tidak bisa dipublish ulang.');
}
if (in_array($submissionType, ['Revision', 'Obsolete']) && !$document) {
    throw new \Exception('Dokumen induk tidak ditemukan.');
}
if ($submissionType === 'New Release' && $document) {
    throw new \Exception('Nomor dokumen sudah terdaftar, tidak bisa New Release.');
}

        if ($document) {

            // =========================
            // UPDATE DOCUMENT
            // =========================
            $document->update([
                'registration_id' => $doc->id,
                'document_type'   => $doc->document_type,
                'remark'          => $remark,
                'document_title'  => $doc->document_title,
                'current_version' => $revisionNumber,
                'file_path'       => $doc->file_path,
                'file_4m_path'    => $doc->file_4m_path,
                'is_active'       => $submissionType === 'Obsolete' ? 0 : 1,
                'dept_from'       => $deptFrom,
                'dept_to'         => $doc->department_id,
                'submitted_by'    => $doc->created_by,
                'submitted_at'    => $doc->created_at,
                'published_by'    => auth()->id(),
                'published_at'    => now(),
            ]);

        } else {

            // =========================
            // CREATE (FIRST TIME)
            // =========================
            Document::create([
                'registration_id' => $doc->id,
                'document_number' => $doc->document_number,
                'document_type'   => $doc->document_type,
                'remark'          => $remark,
                'document_title'  => $doc->document_title,
                'current_version' => $revisionNumber,
                'file_path'       => $doc->file_path,
                'file_4m_path'    => $doc->file_4m_path,
                'is_active'       => $submissionType === 'Obsolete' ? 0 : 1,
                'dept_from'       => $deptFrom,
                'dept_to'         => $doc->department_id,
                'submitted_by'    => $doc->created_by,
                'submitted_at'    => $doc->created_at,
                'published_by'    => auth()->id(),
                'published_at'    => now(),
            ]);
        }

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Document updated (no versioning)'
        ]);

    } catch (\Exception $e) {

        DB::rollBack();

        return response()->json([
            'success' => false,
            'message' => 'Failed to authorize document',
            'error'   => $e->getMessage()
        ], 500);
    }
}

public function edit($id)
    {
         $document = DocumentRegistration::with('copies')->findOrFail($id);
        $departments = Department::whereNotIn('id', [2,3,5,11,15,18,20,21])
    ->orderBy('name')
    ->get();

        // Dokumen lama bisa saja punya department_id (approval atau copy) yang
        // masuk daftar exclude di atas — tetap tampilkan itu biar select terisi.
        $usedIds = collect([$document->department_id])
            ->merge($document->copies->pluck('department_id'))
            ->filter()
            ->unique();
        $missingIds = $usedIds->diff($departments->pluck('id'));
        if ($missingIds->isNotEmpty()) {
            $departments = $departments
                ->merge(Department::whereIn('id', $missingIds)->get())
                ->sortBy('name')
                ->values();
        }

        return view('mr.edit-document', compact('departments','document'));
    }

public function show($id)
{
    $document = DocumentRegistration::findOrFail($id);
    $user = auth()->user();

    $isOwner = $document->created_by === $user->id;

    // Sama seperti isSPVTarget di data(): departemen di-expand lewat
    // resolveDepartmentGroup() (mis. HRGAIT = 2,3,5 dianggap satu grup)
    // supaya SPV di grup yang sama tetap kebagian tombol approve.
    $departmentIds = $user->departments->pluck('id')
        ->flatMap(fn($deptId) => $this->resolveDepartmentGroup($deptId))
        ->unique();

    $isSPVTarget = $departmentIds->contains($document->department_id)
        && $user->roles->pluck('name')->intersect([
            'Supervisor Special Access',
            'Manager Special Access',
        ])->isNotEmpty();

    $isMR = $user->departments->contains('name', 'Management Representative');

    return view('mr.detail-document', compact('document', 'isOwner', 'isSPVTarget', 'isMR'));
}

public function addNote(Request $request, $id)
{
    $request->validate([
        'note' => 'required|string',
        'image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048'
    ]);

    $document = Document::findOrFail($id);

    $imagePath = null;
    if ($request->hasFile('image')) {
        $imagePath = $request->file('image')->store('notes', 'public');
    }

    $note = $document->notes()->create([
        'user_id' => auth()->id(),
       'note' => $request->content, // hanya teks note
    'image' => $imagePath,       // hanya simpan path image
        'created_at' => now()
    ]);

    return response()->json([
        'success' => true,
        'note' => [
            'user' => $note->user->name,
            'avatar' => $note->user->avatar ? asset('storage/'.$note->user->avatar) : asset('img/avatar-dummy.png'),
             'content' => $note->note, // teks note
            'created_at' => $note->created_at->format('d M Y H:i')
        ]
    ]);
}




public function destroy($id)
{
    try {
        $document = DocumentRegistration::findOrFail($id);
        $docNumber = $document->document_number;

        // =========================
        // AMBIL DEPT DARI USER PEMBUAT
        // =========================
        $deptFrom = optional($document->createdBy?->departments->first())->id;

        // fallback kalau null
        if (!$deptFrom) {
            $deptFrom = 'unknown';
        }

        // =========================
        // NORMALIZE DOC TYPE (WAJIB SAMA DENGAN STORE)
        // =========================
        $docType = strtolower(str_replace(' ', '_', $document->document_type));

        // =========================
        // BASE PATH (PRODUCTION / LOCAL)
        // =========================
        $basePath = is_dir(base_path('../public_html'))
            ? base_path('../public_html')
            : public_path();

        // =========================
        // HAPUS FILE UTAMA
        // =========================
        if ($document->file_path) {

            $filePath = $basePath . "/documents/{$docType}/{$deptFrom}/{$document->file_path}";

            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        // =========================
        // HAPUS FILE 4M
        // =========================
        if ($document->file_4m_path) {

            $file4mPath = $basePath . "/documents/{$docType}/{$deptFrom}/4m/{$document->file_4m_path}";

            if (file_exists($file4mPath)) {
                unlink($file4mPath);
            }
        }

        // =========================
        // HAPUS RELASI
        // =========================
        $document->copies()->delete();
        $document->revision()->delete();

        // =========================
        // HAPUS DATA
        // =========================
        $document->delete();

        return response()->json([
            'success' => true,
            'message' => "Document {$docNumber} deleted successfully.",
            'doc_number' => $docNumber
        ]);

    } catch (\Exception $e) {

        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
}

public function revision($id)
    {
        $doc = Document::with('copies')->findOrFail($id);
        $departments = Department::all();

        return view('mr.revision-document', compact('doc', 'departments'));
    }

    public function generatePdf($id)
{
    ini_set('pcre.backtrack_limit', '10000000');

    $document = DocumentRegistration::with([
        'revision',
        'department',
        'copies.department',
        'copies.registration',
        'copies.takenFrom',
        'createdBy',
        'approvedBy',
        'authorizedBy'
    ])->findOrFail($id);

    /* =====================
       AMBIL REGISTRASI VERSI SEBELUMNYA
       (untuk data "copy was taken")
    ===================== */
    $previousRegistration = DocumentRegistration::where('document_number', $document->document_number)
        ->where('id', '!=', $document->id)
        ->where('created_at', '<', $document->created_at)
        ->orderByDesc('created_at')
        ->first();

    $takenByDept = collect();

    if ($previousRegistration) {
        $takenByDept = DocumentCopy::where('registration_id', $previousRegistration->id)
            ->with('takenFrom')
            ->get()
            ->keyBy('department_id');
    }

    /* =====================
       LOGO BASE64
    ===================== */
    $logoPath = public_path('img/logo-2.jpg');

    $logo = null;

    if (file_exists($logoPath)) {
        $logo = 'data:image/jpeg;base64,' . base64_encode(
            file_get_contents($logoPath)
        );
    }

    $page1 = view('mr.document-pdf', compact('document', 'logo'))->render();
    $page2 = view('mr.doc-distribution-pdf', compact('document', 'logo', 'takenByDept'))->render();

    $mpdf = new Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'margin_top' => 8,
        'margin_bottom' => 8,
        'margin_left' => 8,
        'margin_right' => 8,
        'default_font' => 'dejavusans',
    ]);

    $mpdf->SetTitle('Document Registration Form');

    /*
    |--------------------------------------------------------------------------
    | Write Page 1
    |--------------------------------------------------------------------------
    */
    $mpdf->WriteHTML($page1);

    /*
    |--------------------------------------------------------------------------
    | Page 2
    |--------------------------------------------------------------------------
    */
    $mpdf->AddPage();
    $mpdf->WriteHTML($page2);

    /*
    |--------------------------------------------------------------------------
    | Page 3+
    | Evidence Attachment
    |--------------------------------------------------------------------------
    */
    foreach ($document->copies as $index => $copy) {
        $mpdf->AddPage();
        $mpdf->WriteHTML(
            view('mr.document-evidence', compact('copy', 'index'))->render()
        );
    }

    $filename = ($document->document_number ?? 'document') . '.pdf';

    return response(
        $mpdf->Output(
            $filename,
            \Mpdf\Output\Destination::STRING_RETURN
        ),
        200,
        [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]
    );
}

public function confirmReceived(Request $request, $id)
{
    DB::beginTransaction();

    try {
        $copy = DocumentCopy::with('registration')->findOrFail($id);

        $user = auth()->user();

        $userDeptIds = $user->departments()
            ->pluck('departments.id')
            ->toArray();

        if (!in_array($copy->department_id, $userDeptIds)) {
            abort(403);
        }

        $updated = DocumentCopy::where('id', $id)
            ->whereNull('received_at')
            ->update([
                'received_at' => now(),
                'received_by' => $user->id,
            ]);

        if (!$updated) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Dokumen sudah dikonfirmasi diterima oleh user lain.',
            ], 400);
        }

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Konfirmasi penerimaan dokumen berhasil.',
        ]);

    } catch (\Exception $e) {
        DB::rollBack();

        return response()->json([
            'success' => false,
            'message' => 'Server error',
            'error'   => $e->getMessage(),
        ], 500);
    }
}

}
