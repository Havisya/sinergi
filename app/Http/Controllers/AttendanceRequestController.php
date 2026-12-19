<?php namespace App\Http\Controllers;

use App\Models\AttendanceRequest;
use App\Models\Karyawan;
use App\Models\LeaveQuota;
use App\Models\PermitQuota;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Traits\LogsActivity;


class AttendanceRequestController extends Controller
{
    // Pastikan Trait LogsActivity digunakan agar metode logActivity tersedia
    use LogsActivity; // <<< PERBAIKAN: Tambahkan penggunaan Trait

    /**
     * Helper: Menghitung hari kerja dalam rentang (mengabaikan akhir pekan Sabtu/Minggu).
     */
    private function getWorkingDays(string $dateFrom, string $dateTo): int
    {
        try {
            $start = Carbon::parse($dateFrom);
            $end = Carbon::parse($dateTo);
            if ($start->greaterThan($end)) return 0;

            $period = CarbonPeriod::create($start, $end);
            $workingDays = 0;

            foreach ($period as $date) {
                // Asumsi: Sabtu dan Minggu adalah hari libur (tidak dihitung hari kerja)
                if ($date->dayOfWeek !== Carbon::SATURDAY && $date->dayOfWeek !== Carbon::SUNDAY) {
                    $workingDays++;
                }
            }
            return $workingDays;
        } catch (\Exception $e) {
            Log::error("Error calculating working days: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Admin boleh mengelola pengajuan siapa pun. Role lain hanya miliknya
     * sendiri, jadi nopek diambil dari akun yang login.
     */
    private function useOwnNopek(Request $request): void
    {
        $user = $request->user();
        if ($user->isAdmin()) return;

        abort_if(!$user->nopek, 422, 'Akun ini belum memiliki NOPEK. Hubungi administrator.');
        abort_if(
            $request->filled('nopek') && (string) $request->input('nopek') !== $user->nopek,
            403,
            'Anda hanya dapat membuat pengajuan untuk diri sendiri.'
        );

        $request->merge(['nopek' => $user->nopek]);
    }

    private function authorizeOwner(Request $request, AttendanceRequest $attendanceRequest): void
    {
        $user = $request->user();

        abort_unless(
            $user->isAdmin() || ($user->nopek && $attendanceRequest->nopek === $user->nopek),
            403,
            'Anda hanya dapat mengubah pengajuan milik sendiri.'
        );
    }

    // =================================================================
    // LOGIKA CRUD & INDEX
    // =================================================================

    public function index(Request $request)
    {
        $user = $request->user();

        try {
            // Pekerja hanya melihat pengajuannya sendiri.
            $requests = AttendanceRequest::where('status', 'Pending')
                                         ->when($user->isPekerja(), fn ($q) => $q->where('nopek', $user->nopek))
                                         ->orderBy('date_from', 'asc')
                                         ->get();

            $formattedRequests = $requests->map(function ($item) {
                return [
                    'id' => $item->id,
                    'employee' => $item->employee_name,
                    'nopek' => $item->nopek,
                    // PERBAIKAN: Gunakan null-safe operator untuk date_from/date_to
                    'date_from' => $item->date_from ? $item->date_from->format('Y-m-d') : null,
                    'date_to' => $item->date_to ? $item->date_to->format('Y-m-d') : null,
                    'type' => $item->type,
                    'reason' => $item->reason,
                    'details' => $item->details,
                    'status' => $item->status,
                    'reviewer_notes' => $item->reviewer_notes,
                    'attachment_name' => $item->attachment_name,
                ];
            });

            return response()->json($formattedRequests);

        } catch (\Exception $e) {
            Log::error("Error fetching PENDING attendance requests: " . $e->getMessage());
            return response()->json(['message' => 'Gagal memuat daftar pengajuan presensi.'], 500);
        }
    }

    public function indexHistory()
    {
        try {
            $requests = AttendanceRequest::orderBy('date_from', 'desc')
                                         ->get();

            $formattedRequests = $requests->map(function ($item) {
                return [
                    'id' => $item->id,
                    'employee' => $item->employee_name,
                    'nopek' => $item->nopek,
                    // PERBAIKAN: Gunakan null-safe operator untuk date_from/date_to
                    'date_from' => $item->date_from ? $item->date_from->format('Y-m-d') : null,
                    'date_to' => $item->date_to ? $item->date_to->format('Y-m-d') : null,
                    'type' => $item->type,
                    'reason' => $item->reason,
                    'details' => $item->details,
                    'status' => $item->status,
                    'reviewer_notes' => $item->reviewer_notes,
                    'attachment_name' => $item->attachment_name,
                ];
            });

            return response()->json($formattedRequests);

        } catch (\Exception $e) {
            Log::error("Error fetching ALL attendance history: " . $e->getMessage());
            return response()->json(['message' => 'Gagal memuat riwayat pengajuan.'], 500);
        }
    }


    /**
     * Menyimpan pengajuan baru.
     */
    public function store(Request $request)
    {
        $this->useOwnNopek($request);

        try {
            $validatedData = $request->validate([
                'nopek' => 'required|string|max:255',
                'date_from' => 'required|date',
                'date_to' => 'required|date|after_or_equal:date_from',
                'type' => 'required|in:Izin Cuti,Izin Sakit,Izin Khusus,Cuti Tahunan',
                'reason' => 'required|string|max:255',
                'details' => 'nullable|string',
                'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            ], [
                'attachment.mimes' => 'Lampiran harus berupa PDF, JPG, atau PNG.',
                'attachment.max' => 'Ukuran lampiran paling besar 5 MB.',
                'attachment.uploaded' => 'Lampiran gagal dikirim. Ukurannya mungkin terlalu besar.',
            ]);

            $employee = Karyawan::where('nopek', $validatedData['nopek'])->first();
            if (!$employee) {
                return response()->json(['message' => 'Nopek tidak valid atau karyawan tidak ditemukan.'], 404);
            }

            $file = $request->file('attachment');
            $attachmentPath = $file?->store('lampiran/' . Carbon::now()->format('Y/m'), 'local');
            if ($file && !$attachmentPath) throw new \RuntimeException('Lampiran gagal disimpan.');

            $request = AttendanceRequest::create([
                'attachment_path' => $attachmentPath,
                'attachment_name' => $file ? Str::limit($file->getClientOriginalName(), 200, '') : null,
                'nopek' => $validatedData['nopek'],
                'employee_name' => $employee->name,
                'date_from' => $validatedData['date_from'],
                'date_to' => $validatedData['date_to'],
                'type' => $validatedData['type'],
                'reason' => $validatedData['reason'],
                'details' => $validatedData['details'] ?? '',
                'status' => 'Pending',
                'quota_deducted' => false,
            ]);

            // --- LOG AKTIVITAS ---
            $this->logActivity(
                'CREATE',
                "Mengajukan {$request->type} untuk {$employee->name} ({$validatedData['date_from']} s/d {$validatedData['date_to']}).",
                'Presensi'
            );


            return response()->json($request, 201);

        } catch (ValidationException $e) {
            Log::warning("Validation failed on store: " . $e->getMessage());
            $errors = $e->errors();
            return response()->json([
                'errors' => $errors,
                'message' => $errors['attachment'][0] ?? 'Tipe pengajuan tidak valid atau data kurang lengkap.',
            ], 422);
        }
    }

    /**
     * Memperbarui pengajuan yang spesifik.
     */
    public function update(Request $request, $id)
    {
        // Dikunci supaya tidak berubah saat sedang disetujui atau ditolak.
        return DB::transaction(fn () => $this->updateLocked($request, $id));
    }

    private function updateLocked(Request $request, $id)
    {
        $attendanceRequest = AttendanceRequest::lockForUpdate()->findOrFail($id);
        $this->authorizeOwner($request, $attendanceRequest);

        if ($attendanceRequest->status !== 'Pending') {
            return response()->json(['message' => 'Pengajuan yang sudah diproses tidak dapat diubah.'], 403);
        }

        $this->useOwnNopek($request);

        try {
            $validatedData = $request->validate([
                'nopek' => 'required|string|max:255',
                'date_from' => 'required|date',
                'date_to' => 'required|date|after_or_equal:date_from',
                'type' => 'required|in:Izin Cuti,Izin Sakit,Izin Khusus,Cuti Tahunan',
                'reason' => 'required|string|max:255',
                'details' => 'nullable|string',
            ]);

            $employee = Karyawan::where('nopek', $validatedData['nopek'])->first();
            if (!$employee) {
                return response()->json(['message' => 'Nopek tidak valid atau karyawan tidak ditemukan.'], 404);
            }

            $attendanceRequest->update([
                'nopek' => $validatedData['nopek'],
                'employee_name' => $employee->name,
                'date_from' => $validatedData['date_from'],
                'date_to' => $validatedData['date_to'],
                'type' => $validatedData['type'],
                'reason' => $validatedData['reason'],
                'details' => $validatedData['details'] ?? '',
                'status' => 'Pending',
                'quota_deducted' => false,
            ]);

            $this->logActivity(
                'UPDATE',
                "Mengubah pengajuan {$attendanceRequest->type} untuk {$attendanceRequest->employee_name} (ID: {$id}).",
                'Presensi'
            );

            return response()->json($attendanceRequest, 200);

        } catch (ValidationException $e) {
            Log::warning("Validation failed on update: " . $e->getMessage());
            return response()->json(['errors' => $e->errors(), 'message' => 'Tipe pengajuan tidak valid atau data kurang lengkap.'], 422);
        }
    }

    /**
     * Menghapus pengajuan.
     */
    public function destroy(Request $request, $id)
    {
        return DB::transaction(fn () => $this->destroyLocked($request, $id));
    }

    private function destroyLocked(Request $request, $id)
    {
        $attendanceRequest = AttendanceRequest::lockForUpdate()->findOrFail($id);
        $this->authorizeOwner($request, $attendanceRequest);

        // Menghapus pengajuan yang sudah diproses akan menghilangkan catatan kuota.
        if ($attendanceRequest->status !== 'Pending' && !$request->user()->isAdmin()) {
            return response()->json(['message' => 'Pengajuan yang sudah diproses tidak dapat dihapus.'], 403);
        }

        if ($attendanceRequest->status === 'Approved' && $attendanceRequest->quota_deducted) {
             Log::warning("Pengajuan disetujui dihapus. Kuota perlu dikembalikan secara manual.");
        }

        // PERBAIKAN: Definisikan $details sebelum pemanggilan logActivity
        $details = "Menghapus pengajuan {$attendanceRequest->type} dari {$attendanceRequest->employee_name} (ID: {$id}).";

        $attendanceRequest->delete();
        if ($path = $attendanceRequest->attachment_path) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($path));
        }

        // --- LOG AKTIVITAS ---
        $this->logActivity('DELETE', $details, 'Presensi'); // $details sekarang terdefinisi

        return response()->json(null, 204);
    }

    // =================================================================
    // PENGAJUAN SAYA (Aplikasi mobile)
    // =================================================================

    private const STATUS_LABELS = [
        'Pending' => ['menunggu', 'Menunggu persetujuan'],
        'Approved' => ['disetujui', 'Disetujui'],
        'Rejected' => ['ditolak', 'Ditolak'],
    ];

    /** Endpoint: GET /api/leave-requests?status=menunggu&page=1&per_page=20 */
    public function mine(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:menunggu,disetujui,ditolak',
            'per_page' => 'nullable|integer|between:1,100',
        ]);
        $nopek = $request->user()->nopek;
        abort_if(!$nopek, 422, 'Akun ini belum memiliki NOPEK. Hubungi administrator.');

        $statuses = array_combine(array_column(self::STATUS_LABELS, 0), array_keys(self::STATUS_LABELS));
        $page = AttendanceRequest::with('reviewer:id,name')
            ->where('nopek', $nopek)
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $statuses[$status]))
            ->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'status' => 'success',
            'message' => 'Data berhasil diambil',
            'data' => array_map(fn ($item) => $this->mineData($item), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /** Endpoint: GET /api/leave-requests/{id}. Pengajuan orang lain dijawab 404. */
    public function showMine(Request $request, $id)
    {
        $nopek = $request->user()->nopek;
        abort_if(!$nopek, 404, 'Data tidak ditemukan.');

        return response()->json([
            'status' => 'success',
            'message' => 'Data berhasil diambil',
            'data' => $this->mineData(AttendanceRequest::where('nopek', $nopek)->findOrFail($id)),
        ]);
    }

    /** Endpoint: GET /api/leave-requests/{id}/attachment. Pemilik, penyetuju, dan admin. */
    public function attachment(Request $request, $id)
    {
        $user = $request->user();
        $item = AttendanceRequest::findOrFail($id);
        $allowed = $user->isAdmin() || $user->isManajer() || $user->isPengawasFungsi()
            || ($user->nopek && $item->nopek === $user->nopek);
        $disk = Storage::disk('local');
        abort_unless(
            $allowed && $item->attachment_path && $disk->exists($item->attachment_path),
            404,
            'Lampiran tidak ditemukan.'
        );

        return $disk->download($item->attachment_path, $item->attachment_name, ['Cache-Control' => 'private, no-store']);
    }

    private function mineData(AttendanceRequest $item): array
    {
        [$status, $statusLabel] = self::STATUS_LABELS[$item->status];
        $from = $item->date_from->format('Y-m-d');
        $to = $item->date_to->format('Y-m-d');

        return [
            'id' => $item->id,
            'type' => str_contains($item->type, 'Cuti') ? 'cuti' : 'izin',
            'type_label' => $item->type,
            'start_date' => $from,
            'end_date' => $to,
            // Hari kerja, sama dengan jumlah kuota yang dipotong.
            'duration_days' => $this->getWorkingDays($from, $to),
            'reason' => $item->reason,
            'attachment_url' => $item->attachment_path ? url("/api/leave-requests/{$item->id}/attachment") : null,
            'attachment_name' => $item->attachment_name,
            'status' => $status,
            'status_label' => $statusLabel,
            'reviewer_name' => $item->reviewer?->name,
            'review_note' => $item->reviewer_notes,
            'created_at' => $item->created_at?->toIso8601String(),
            'reviewed_at' => $item->reviewed_at?->toIso8601String(),
        ];
    }

    // =================================================================
    // LOGIKA APPROVAL & PEMOTONGAN KUOTA (KRITIS)
    // =================================================================

    public function approve(Request $request, $id)
    {
        return $this->processRequest($request, $id, 'Approved');
    }

    public function reject(Request $request, $id)
    {
        return $this->processRequest($request, $id, 'Rejected');
    }

    private function processRequest(Request $request, $id, $status)
    {
        $request->validate([
            'reviewer_notes' => 'nullable|string|max:500',
        ]);

        try {
            return DB::transaction(fn () => $this->decideLocked($request, $id, $status));
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (\DomainException $e) {
            // Kuota tidak cukup: tidak ada yang tersimpan, alasannya ditampilkan.
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            Log::error("Error processing request ID {$id}: " . $e->getMessage());

            return response()->json(['message' => 'Gagal memproses permintaan. Coba lagi nanti.'], 500);
        }
    }

    /** Dipanggil di dalam transaksi. Baris dikunci supaya hanya satu keputusan yang tersimpan. */
    private function decideLocked(Request $request, $id, $status)
    {
        $attendanceRequest = AttendanceRequest::lockForUpdate()->findOrFail($id);

        $reviewerNopek = $request->user()->nopek;
        if ($reviewerNopek && $attendanceRequest->nopek === $reviewerNopek) {
            return response()->json(['message' => 'Anda tidak dapat memproses pengajuan sendiri.'], 403);
        }

        if ($attendanceRequest->status !== 'Pending') {
            return response()->json(['message' => "Permintaan sudah berstatus '{$attendanceRequest->status}'."], 409);
        }

        $attendanceRequest->update([
            'status' => $status,
            'reviewer_notes' => $request->input('reviewer_notes'),
            'reviewer_id' => $request->user()->id,
            'reviewed_at' => Carbon::now(),
        ]);

        if ($status === 'Approved') {
            $this->updateQuotaBasedOnRequest($attendanceRequest);
        }

        $this->logActivity(
            $status === 'Approved' ? 'APPROVE' : 'REJECT',
            "{$status} permintaan {$attendanceRequest->type} dari {$attendanceRequest->employee_name} ({$attendanceRequest->date_from->format('Y-m-d')})",
            'Presensi'
        );

        Log::info("Pengajuan Presensi ID: {$id} ({$attendanceRequest->type}) dari {$attendanceRequest->employee_name} berhasil diubah statusnya menjadi: {$status}.");

        return response()->json(['message' => "Permintaan berhasil di{$status}."], 200);
    }

    /**
     * Logika KRITIS untuk memotong kuota cuti/izin.
     */
    private function updateQuotaBasedOnRequest(AttendanceRequest $request)
    {
        if ($request->quota_deducted) {
             Log::warning("Kuota sudah pernah dikurangi untuk Request ID {$request->id}. Melewatkan pengurangan.");
             return;
        }

        $nopek = $request->nopek;
        $type = $request->type;
        // Tanggal sudah menjadi objek Carbon karena dari model (Casts)
        $daysTaken = $this->getWorkingDays($request->date_from->format('Y-m-d'), $request->date_to->format('Y-m-d'));

        if ($daysTaken === 0) {
            Log::warning("Request ID {$request->id} (Type: {$type}) mengambil 0 hari kerja. Tidak ada kuota yang dipotong.");
            $request->update(['quota_deducted' => true]);
            return;
        }

        try {
            switch ($type) {
                // KASUS 1: IZIN CUTI / CUTI TAHUNAN -> Kurangi LeaveQuota::leave_taken
                case 'Izin Cuti':
                case 'Cuti Tahunan':
                    // Menggunakan LeaveQuota untuk cuti tahunan
                    $quota = LeaveQuota::lockForUpdate()->firstOrCreate(
                        ['nopek' => $nopek],
                        ['annual_quota' => 12, 'leave_taken' => 0, 'sick_leave_taken' => 0]
                    );

                    $sisaCuti = $quota->annual_quota - $quota->leave_taken;

                    if ($sisaCuti < $daysTaken) {
                         throw new \DomainException("Kuota cuti tahunan tidak cukup. Tersisa: " . $sisaCuti . " hari.");
                    }

                    $quota->leave_taken += $daysTaken;
                    $quota->save();
                    Log::info("Kuota Cuti Tahunan untuk {$nopek} dipotong sebanyak {$daysTaken} hari (Total diambil: {$quota->leave_taken}).");
                    break;

                // KASUS 2: IZIN SAKIT / IZIN KHUSUS -> Kurangi PermitQuota::permit_taken
                case 'Izin Sakit':
                case 'Izin Khusus':
                    // Menggunakan PermitQuota untuk izin khusus/sakit
                    $quota = PermitQuota::lockForUpdate()->firstOrCreate(
                        ['nopek' => $nopek],
                        ['permit_quota' => 5, 'permit_taken' => 0]
                    );

                    $sisaIzin = $quota->permit_quota - $quota->permit_taken;

                    if ($sisaIzin < $daysTaken) {
                         throw new \DomainException("Kuota izin tidak cukup. Tersisa: " . $sisaIzin . " hari.");
                    }

                    $quota->permit_taken += $daysTaken;
                    $quota->save();
                    Log::info("Kuota Izin (Sakit/Khusus) untuk {$nopek} dipotong sebanyak {$daysTaken} hari (Total diambil: {$quota->permit_taken}).");
                    break;

                default:
                    Log::info("Pengajuan Tipe {$type} tidak memotong kuota cuti/izin.");
                    break;
            }

            // Tandai sudah dipotong
            $request->update(['quota_deducted' => true]);

        } catch (\DomainException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error("FATAL: Gagal memotong kuota untuk NOP: {$nopek}, Tipe: {$type}. Error: " . $e->getMessage());
            throw $e;
        }
    }
}
