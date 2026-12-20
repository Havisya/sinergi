<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\AttendanceEvidence;
use App\Models\AttendanceRequest;
use App\Models\Karyawan;
use App\Models\KunjunganDinas;
use App\Models\LeaveQuota;
use App\Models\Location;
use App\Models\PermitQuota;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * API yang dipakai aplikasi E-Presensi.
 *
 * Setiap tes membuat seluruh tabel dari migration (SQLite di memori), jadi
 * migration yang rusak atau hilang langsung ketahuan di sini.
 */
class MobileApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Jangan pernah membuat tabel di database sungguhan.
        $this->assertSame(':memory:', config('database.connections.' . config('database.default') . '.database'));

        $this->artisan('migrate')->assertExitCode(0);
        $this->travelTo('2026-12-16 07:20:00'); // Rabu

        foreach (['100' => 'Andi', '200' => 'Budi', '300' => 'Citra'] as $nopek => $name) {
            Karyawan::create([
                'nopek' => (string) $nopek, 'name' => $name, 'position' => 'Operator',
                'work_system' => 'Non-Shift', 'status' => 'Aktif',
            ]);
        }
    }

    // --- Error handler ---

    public function test_errors_keep_their_own_status_code(): void
    {
        $this->user('pekerja', '100');

        $this->postJson('/api/login', [])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/login', ['email' => 'andi@contoh.com', 'password' => 'salah'])->assertStatus(422);
        $this->post('/api/login', [])->assertStatus(422); // tanpa header Accept
        $this->getJson('/api/me')->assertStatus(401);
    }

    public function test_missing_data_is_404_without_technical_detail(): void
    {
        $this->actAs('manager', '300');

        $this->postJson('/api/absensi/approve/999')
            ->assertStatus(404)
            ->assertExactJson(['status' => 'error', 'message' => 'Data tidak ditemukan.']);
    }

    public function test_unexpected_errors_are_still_500(): void
    {
        $this->actAs('pekerja', '100');
        Schema::drop('absensi');

        $this->getJson('/api/attendance/today')
            ->assertStatus(500)->assertJsonPath('message', 'Terjadi kesalahan server.');
        $this->getJson('/api/attendance/history?start_date=2026-12-01&end_date=2026-12-31')->assertStatus(500);
    }

    /** Teks di luar tag PHP ikut terkirim ke aplikasi dan merusak foto serta PDF. */
    public function test_php_files_do_not_print_stray_text(): void
    {
        foreach (['app', 'bootstrap', 'config', 'routes'] as $folder) {
            foreach (File::allFiles(base_path($folder)) as $file) {
                if ($file->getExtension() !== 'php') continue;
                $this->assertStringStartsWith('<?php', $file->getContents(), $file->getPathname());
            }
        }
    }

    // --- Login dan profil ---

    public function test_login_attempts_are_limited_per_account(): void
    {
        $this->user('pekerja', '100');
        $wrong = ['email' => 'andi@contoh.com', 'password' => 'salah'];

        for ($i = 0; $i < 5; $i++) $this->postJson('/api/login', $wrong)->assertStatus(422);
        $this->postJson('/api/login', ['email' => ' ANDI@contoh.com'] + $wrong)
            ->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.');

        // Akun lain di jaringan yang sama tidak ikut terkunci.
        $this->postJson('/api/login', ['email' => 'lain@contoh.com'] + $wrong)->assertStatus(422);

        $this->travel(61)->seconds();
        $this->postJson('/api/login', ['email' => 'andi@contoh.com', 'password' => 'rahasia123'])->assertOk();
    }

    public function test_login_and_me_return_nopek_and_position(): void
    {
        $this->user('pekerja', '100');

        $token = $this->postJson('/api/login', ['email' => 'andi@contoh.com', 'password' => 'rahasia123'])
            ->assertOk()
            ->assertJsonPath('data.nopek', '100')
            ->assertJsonPath('data.position', 'Operator')
            ->json('token');

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.nopek', '100')
            ->assertJsonPath('data.position', 'Operator')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.karyawan');
    }

    public function test_account_without_nopek_can_log_in_but_not_clock_in(): void
    {
        $this->user('pengawas', null);
        $this->postJson('/api/login', ['email' => 'andi@contoh.com', 'password' => 'rahasia123'])
            ->assertOk()->assertJsonPath('data.nopek', null)->assertJsonPath('data.position', null);

        $this->getJson('/api/attendance/today')->assertStatus(422);
        $this->postJson('/api/clockin', ['nip' => '100'])->assertStatus(422);
        $this->assertSame(0, Absensi::count());
    }

    // --- Presensi ---

    public function test_attendance_follows_a_normal_day(): void
    {
        $this->actAs('pekerja', '100');
        $this->assertState('belum_masuk');
        $this->postJson('/api/clockout')->assertStatus(409);

        // Jam dari HP diabaikan.
        $this->postJson('/api/clockin', [
            'nip' => '100', 'absent_date' => '2020-01-01', 'absent_time' => '01:00:00', 'device_id' => 'E-Presensi Mobile',
        ])->assertStatus(201);
        $this->assertSame('2026-12-16 07:20:00', Absensi::sole()->clock_in_time->toDateTimeString());
        $this->assertSame('Tepat Waktu | Belum Keluar', Absensi::sole()->status);
        $this->assertState('sudah_masuk')
            ->assertJsonPath('data.check_in_at', '2026-12-16T07:20:00+07:00')
            ->assertJsonPath('data.check_out_at', null);

        // Absen masuk kedua tidak berubah menjadi absen pulang.
        $this->postJson('/api/clockin')->assertStatus(409);
        $this->assertNull(Absensi::sole()->clock_out_time);

        $this->travelTo('2026-12-16 16:05:00');
        $this->postJson('/api/clockout', ['nip' => '100', 'absent_date' => '2020-01-01', 'absent_time' => '01:00:00'])
            ->assertOk();
        $this->assertSame('2026-12-16 16:05:00', Absensi::sole()->clock_out_time->toDateTimeString());
        $this->assertState('sudah_pulang');
        $this->postJson('/api/clockout')->assertStatus(409);
        $this->postJson('/api/clockin')->assertStatus(409);

        $this->travelTo('2026-12-17 07:00:00');
        $this->assertState('belum_masuk');
    }

    public function test_nobody_can_clock_in_or_out_for_someone_else(): void
    {
        $this->record('200', '2026-12-16 07:00:00');
        foreach (['pekerja', 'pengawas', 'manager'] as $role) {
            $this->actAs($role, '100');
            $body = ['nip' => '200', 'absent_date' => '2026-12-16', 'absent_time' => '07:20:00'];
            $this->postJson('/api/clockin', $body)->assertStatus(403);
            $this->postJson('/api/clockout', $body)->assertStatus(403);
        }
        $this->assertNull(Absensi::sole()->clock_out_time);
    }

    public function test_night_shift_stays_one_record_across_midnight(): void
    {
        $this->actAs('pekerja', '100');
        $this->travelTo('2026-12-16 22:50:00');
        $this->postJson('/api/clockin')->assertStatus(201);
        $this->assertState('sudah_masuk')->assertJsonPath('data.date', '2026-12-17');

        $this->travelTo('2026-12-17 07:10:00');
        $this->assertState('sudah_masuk');
        $this->postJson('/api/clockout')->assertOk();
        $this->assertState('sudah_pulang');
    }

    /** @return array<string, array{string, string, ?string, string}> */
    public static function shifts(): array
    {
        return [
            'shift 00 datang 23:50' => ['00:00-08:00', '2026-12-15 23:50:00', '2026-12-16 08:05:00', 'Tepat Waktu'],
            'shift 00 datang 22:30' => ['00:00-08:00', '2026-12-15 22:30:00', '2026-12-16 08:05:00', 'Tepat Waktu'],
            'shift 00 belum pulang' => ['00:00-08:00', '2026-12-15 23:50:00', null, 'Tepat Waktu | Belum Keluar'],
            'shift 00 pulang cepat' => ['00:00-08:00', '2026-12-15 23:50:00', '2026-12-16 07:00:00', 'Tepat Waktu | Pulang Cepat'],
            'shift 00 lembur' => ['00:00-08:00', '2026-12-15 23:50:00', '2026-12-16 09:00:00', 'Tepat Waktu | Lembur'],
            'shift 00 terlambat' => ['00:00-08:00', '2026-12-16 00:20:00', '2026-12-16 08:05:00', 'Terlambat (20m) | Tepat Waktu'],
            'shift 23 tepat waktu' => ['23:00-07:00', '2026-12-15 22:50:00', '2026-12-16 07:05:00', 'Tepat Waktu'],
            'shift 23 terlambat lewat tengah malam' => ['23:00-07:00', '2026-12-16 00:10:00', '2026-12-16 07:05:00', 'Terlambat (70m) | Tepat Waktu'],
            'shift 16 pulang lewat tengah malam' => ['16:00-00:00', '2026-12-15 15:55:00', '2026-12-16 00:05:00', 'Tepat Waktu'],
            'shift pagi' => ['07:30 - 16:00', '2026-12-16 07:20:00', '2026-12-16 16:05:00', 'Tepat Waktu'],
            'shift pagi terlambat' => ['07:30 - 16:00', '2026-12-16 07:40:00', '2026-12-16 15:00:00', 'Terlambat (10m) | Pulang Cepat'],
            'shift pagi baru tap sore' => ['07:30 - 16:00', '2026-12-16 16:05:00', null, 'Tidak Hadir'],
            'shift pagi baru tap malam' => ['07:30 - 16:00', '2026-12-15 21:30:00', null, 'Tidak Hadir'],
        ];
    }

    #[DataProvider('shifts')]
    public function test_status_per_shift(string $shift, string $in, ?string $out, string $expected): void
    {
        Schedule::create([
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'shift_type' => 'Pagi', 'work_system' => 'Shift',
            'supervisor' => '-', 'schedule' => $shift, 'employee_nipeks' => ['100'], 'status' => 'Aktif',
        ]);
        $this->actAs('pekerja', '100');

        $this->travelTo($in);
        $this->postJson('/api/clockin')->assertStatus(201);
        if ($out) {
            $this->travelTo($out);
            $this->postJson('/api/clockout')->assertOk();
        }

        $this->assertSame($expected, Absensi::sole()->status);
        // Riwayat menghitung ulang statusnya dan harus memberi hasil yang sama.
        $this->getJson('/api/attendance/history?start_date=2026-12-01&end_date=2026-12-31')
            ->assertJsonPath('data.days.0.status_label', str_replace(' | ', ', ', $expected));
    }

    public function test_roster_shows_early_midnight_shift_as_present(): void
    {
        Schedule::create([
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'shift_type' => 'Pagi', 'work_system' => 'Shift',
            'supervisor' => '-', 'schedule' => '00:00-08:00', 'employee_nipeks' => ['100'], 'status' => 'Aktif',
        ]);
        $this->record('100', '2026-12-15 23:50:00');
        $this->actAs('admin', null);

        $this->getJson('/api/absensi/roster-statuses?nipeks[]=100&date=2026-12-16')->assertOk()->assertJson(['100' => 'green']);
    }

    public function test_evening_shift_can_clock_out_after_midnight(): void
    {
        $this->record('100', '2026-12-15 15:55:00');
        $this->actAs('pekerja', '100');

        foreach (['2026-12-15 22:00:00', '2026-12-16 00:10:00'] as $time) {
            $this->travelTo($time);
            $this->assertState('sudah_masuk')->assertJsonPath('data.date', '2026-12-15');
        }
        $this->postJson('/api/clockout')->assertOk();
    }

    public function test_forgotten_clock_out_does_not_block_the_next_day(): void
    {
        $old = $this->record('100', '2026-12-14 07:20:00');
        $this->actAs('pekerja', '100');

        $this->assertState('belum_masuk');
        $this->postJson('/api/clockout')->assertStatus(409);
        $this->postJson('/api/clockin')->assertStatus(201);
        $this->assertNull($old->fresh()->clock_out_time);
    }

    public function test_admin_can_still_record_attendance_for_an_employee(): void
    {
        $this->actAs('admin', null);
        $body = ['nip' => '200', 'absent_date' => '2026-12-15', 'absent_time' => '07:25:00'];

        $this->postJson('/api/clockin', $body)->assertStatus(201);
        $this->postJson('/api/clockin', ['absent_time' => '16:01:00'] + $body)->assertOk();
        $this->assertSame('2026-12-15 16:01:00', Absensi::sole()->clock_out_time->toDateTimeString());
    }

    public function test_only_admins_can_correct_attendance(): void
    {
        $record = $this->record('200', '2026-12-15 09:00:00');
        $body = ['nip' => '200', 'date' => '2026-12-16', 'time' => '07:00', 'alasan' => 'Lupa', 'correction_type' => 'IN'];

        foreach (['pekerja', 'pengawas', 'manager'] as $role) {
            $this->actAs($role, '100');
            $this->postJson('/api/absensi/koreksi', $body)->assertStatus(403);
        }
        $this->assertSame('2026-12-15 09:00:00', $record->fresh()->clock_in_time->toDateTimeString());

        // Lolos pemeriksaan role, berhenti di validasi.
        foreach (['admin', 'super admin', 'hr admin', 'lokasi admin'] as $role) {
            $this->actAs($role, null);
            $this->postJson('/api/absensi/koreksi', [])->assertStatus(422);
        }
    }

    // --- Presensi dengan foto dan lokasi ---

    public function test_check_in_and_out_store_photo_and_location_privately(): void
    {
        Storage::fake('local');
        $this->actAs('pekerja', '100');

        $this->post('/api/attendance/check-in', $this->evidence())
            ->assertStatus(201)
            ->assertJsonPath('data.state', 'sudah_masuk')
            ->assertJsonPath('data.check_in_at', '2026-12-16T07:20:00+07:00');
        $this->post('/api/attendance/check-in', $this->evidence())
            ->assertStatus(409)->assertJsonPath('message', 'Anda sudah absen masuk.');

        $this->travelTo('2026-12-16 16:05:00');
        $this->post('/api/attendance/check-out', $this->evidence())
            ->assertStatus(201)->assertJsonPath('data.state', 'sudah_pulang');

        $this->assertSame(['in', 'out'], AttendanceEvidence::orderBy('id')->pluck('type')->all());
        $evidence = AttendanceEvidence::first();
        $this->assertEqualsWithDelta(0.5511, (float) $evidence->latitude, 0.0000001);
        $this->assertSame('2026-12-16 07:19:30', $evidence->photo_taken_at->toDateTimeString()); // dari 00:19:30Z
        $this->assertCount(2, Storage::disk('local')->allFiles());

        $url = "/api/attendance/{$evidence->absensi_id}/photo/in";
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        foreach (['pekerja', 'manager', 'pengawas'] as $role) {
            $this->actAs($role, '200');
            $this->get($url)->assertStatus(404);
        }
        $this->actAs('admin', null);
        $this->get($url)->assertOk();
    }

    public function test_bad_evidence_is_refused_and_nothing_is_saved(): void
    {
        Storage::fake('local');
        $this->actAs('pekerja', '100');

        foreach ([
            ['is_mocked' => '1'], ['is_mocked' => null], ['photo' => null], ['latitude' => '91'], ['longitude' => 'abc'],
            ['photo' => UploadedFile::fake()->create('foto.jpg', 10, 'application/pdf')],
            ['photo' => UploadedFile::fake()->image('foto.jpg')->size(5121)],
        ] as $change) {
            $this->post('/api/attendance/check-in', $change + $this->evidence())->assertStatus(422);
        }
        $this->post('/api/attendance/check-in', ['nip' => '200'] + $this->evidence())->assertStatus(403);
        $this->post('/api/attendance/check-out', $this->evidence())->assertStatus(409);

        $this->assertSame(0, Absensi::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseHas('activity_logs', ['action' => 'TOLAK']);
    }

    public function test_outside_the_work_area_is_refused(): void
    {
        Storage::fake('local');
        $this->actAs('pekerja', '100');
        $this->getJson('/api/attendance/today')
            ->assertJsonPath('data.work_area.exempt', false)
            ->assertJsonPath('data.work_area.locations.0.latitude', 0.551013)
            ->assertJsonPath('data.work_area.locations.0.longitude', 101.461516)
            ->assertJsonPath('data.work_area.locations.0.radius_meters', 200);

        // 0,0018 derajat lintang = 200,2 m.
        $this->post('/api/attendance/check-in', ['latitude' => '0.552813', 'longitude' => '101.461516'] + $this->evidence())
            ->assertStatus(422)
            ->assertJsonPath('message', 'Anda berada sekitar 201 m dari lokasi kerja. Absen hanya bisa dalam jarak 200 m.');
        $message = $this->post('/api/attendance/check-in', ['latitude' => '0.5', 'accuracy' => '900'] + $this->evidence())
            ->assertStatus(422)->json('message');
        $this->assertStringContainsString('5,7 km', $message);
        $this->assertStringContainsString('kurang akurat', $message);
        $this->assertSame(0, Absensi::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // 199 m masih diterima; absen pulang diperiksa juga.
        $this->post('/api/attendance/check-in', ['latitude' => '0.552803', 'longitude' => '101.461516'] + $this->evidence())
            ->assertStatus(201);
        $this->assertSame(200, AttendanceEvidence::first()->distance_meters);
        $this->assertFalse(AttendanceEvidence::first()->outside_work_area);
        $this->travelTo('2026-12-16 16:05:00');
        $this->post('/api/attendance/check-out', ['latitude' => '0.56'] + $this->evidence())->assertStatus(422);
        $this->post('/api/attendance/check-out', $this->evidence())->assertStatus(201);
        $this->history('2026-12-16')->assertJsonPath('data.days.0.status_label', 'Tepat Waktu');
    }

    public function test_official_trip_is_accepted_outside_with_a_mark(): void
    {
        Storage::fake('local');
        $trip = KunjunganDinas::create(['nopek' => '200', 'name' => 'Budi', 'date' => '2026-12-16', 'destination' => 'Dumai']);
        $this->actAs('pekerja', '100');
        $dumai = ['latitude' => '1.68', 'longitude' => '101.45'] + $this->evidence();

        $this->post('/api/attendance/check-in', $dumai)->assertStatus(422); // dinas milik orang lain
        $trip->update(['nopek' => '100', 'date' => '2026-12-17']);
        $this->post('/api/attendance/check-in', $dumai)->assertStatus(422); // dinasnya besok
        $trip->update(['date' => '2026-12-16']);

        $this->post('/api/attendance/check-in', $dumai)
            ->assertStatus(201)->assertJsonPath('data.work_area.exempt', true);
        $this->assertTrue(AttendanceEvidence::first()->outside_work_area);
        $this->assertGreaterThan(100000, AttendanceEvidence::first()->distance_meters);
        $this->history('2026-12-16')
            ->assertJsonPath('data.days.0.status', 'tepat_waktu')
            ->assertJsonPath('data.days.0.status_label', 'Tepat Waktu, Belum Keluar, Di luar lokasi');

        $this->actAs('admin', null);
        $this->getJson('/api/absensi?start_date=2026-12-16&end_date=2026-12-16')
            ->assertOk()->assertJsonFragment(['nopek' => '100', 'outside_work_area' => true]);
    }

    public function test_admin_can_manage_the_work_area(): void
    {
        Storage::fake('local');
        $this->actAs('admin', null);
        $url = '/api/settings/locations';
        $id = Location::firstOrFail()->id;

        // Web yang hanya mengirim nama dan alamat tidak menghapus titiknya.
        $this->putJson("{$url}/{$id}", ['name' => 'Kantor', 'address' => 'Jl. A'])->assertOk();
        $this->getJson($url)->assertJsonPath('0.latitude', 0.551013)->assertJsonPath('0.name', 'Kantor');

        foreach ([['latitude' => 91, 'longitude' => 1], ['latitude' => 1], ['radius_meters' => 5], ['radius_meters' => null]] as $bad) {
            $this->putJson("{$url}/{$id}", ['name' => 'Kantor'] + $bad)->assertStatus(422);
        }
        $this->postJson($url, ['name' => 'Dumai', 'address' => 'Jl. B', 'latitude' => 1.68, 'longitude' => 101.45, 'radius_meters' => 300])
            ->assertStatus(201);
        $this->postJson($url, ['name' => 'Tanpa titik', 'address' => 'Jl. C'])->assertStatus(201);

        $this->actAs('pekerja', '100');
        $this->getJson('/api/attendance/today')->assertJsonCount(2, 'data.work_area.locations');
        $this->post('/api/attendance/check-in', ['latitude' => '1.6802', 'longitude' => '101.45'] + $this->evidence())
            ->assertStatus(201); // dekat lokasi kedua

        // Tanpa satu pun titik, absen tidak dibatasi.
        Location::query()->update(['latitude' => null, 'longitude' => null]);
        $this->actAs('pekerja', '200');
        $this->post('/api/attendance/check-in', ['latitude' => '-6.2'] + $this->evidence())->assertStatus(201);
    }

    public function test_attendance_is_not_saved_when_the_evidence_fails(): void
    {
        Storage::fake('local');
        $this->actAs('pekerja', '100');
        Schema::drop('attendance_evidences');

        $this->post('/api/attendance/check-in', $this->evidence())->assertStatus(500);
        $this->assertSame(0, Absensi::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // --- Dashboard ---

    public function test_dashboard_summary_is_personal(): void
    {
        $this->actAs('pekerja', '100');
        $this->getJson('/api/dashboard/summary')->assertOk()->assertJsonPath('data', [
            'attendance_ratio' => null, 'attendance_ratio_period' => null,
            'annual_leave_remaining' => null, 'last_attendance_at' => null,
        ]);

        LeaveQuota::create(['nopek' => '100', 'annual_quota' => 12, 'leave_taken' => 3]);
        $this->record('100', '2026-12-15 07:20:00');
        $this->record('200', '2026-12-16 07:00:00');
        $this->getJson('/api/dashboard/summary')
            ->assertJsonPath('data.annual_leave_remaining', 9)
            ->assertJsonPath('data.last_attendance_at', '2026-12-15T07:20:00+07:00');
    }

    // --- Riwayat ---

    public function test_history_contains_only_own_days_in_the_range(): void
    {
        $this->record('100', '2026-12-14 07:20:00', '2026-12-14 16:05:00');
        $this->record('100', '2026-12-15 07:50:00', '2026-12-15 16:05:00');
        $this->record('100', '2026-11-30 07:20:00', '2026-11-30 16:05:00');
        $this->record('200', '2026-12-14 07:20:00');
        $this->leave('100', 'Izin Sakit', '2026-12-10', 'Approved');
        $this->leave('100', 'Cuti Tahunan', '2026-12-11', 'Approved');
        $this->leave('100', 'Cuti Tahunan', '2026-12-18', 'Pending');
        $this->actAs('pekerja', '100');

        $response = $this->getJson('/api/attendance/history?start_date=2026-12-01&end_date=2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.summary', [
                'present' => 2, 'on_time' => 1, 'late' => 1, 'permit' => 1, 'leave' => 1, 'absent' => null,
            ])
            ->assertJsonPath('data.days.0.status', 'terlambat')
            ->assertJsonPath('data.days.0.check_in_at', '2026-12-15T07:50:00+07:00')
            ->assertJsonPath('data.days.3.status_label', 'Izin Sakit');

        $this->assertSame(
            ['2026-12-15', '2026-12-14', '2026-12-11', '2026-12-10'],
            array_column($response->json('data.days'), 'date')
        );
    }

    public function test_history_range_is_checked(): void
    {
        $this->actAs('pekerja', '100');
        $this->getJson('/api/attendance/history')->assertStatus(422);
        $this->getJson('/api/attendance/history?start_date=2026-12-02&end_date=2026-12-01')->assertStatus(422);
        $this->getJson('/api/attendance/history?start_date=2020-01-01&end_date=2026-12-01')->assertStatus(422);
        $this->getJson('/api/attendance/history?start_date=2026-01-01&end_date=2026-12-31')->assertOk();
    }

    // --- Pengajuan ---

    public function test_worker_only_sees_own_requests(): void
    {
        $own = $this->leave('100', 'Izin Sakit', '2026-12-20');
        $this->leave('200', 'Izin Sakit', '2026-12-20');

        $this->actAs('pekerja', '100');
        $this->getJson('/api/absensi/approval-requests')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $own->id);

        $this->actAs('admin', null);
        $this->getJson('/api/absensi/approval-requests')->assertJsonCount(2);
    }

    public function test_worker_can_only_submit_for_themselves(): void
    {
        $this->actAs('pekerja', '100');
        $body = ['type' => 'Cuti Tahunan', 'date_from' => '2026-12-21', 'date_to' => '2026-12-22', 'reason' => 'Keluarga'];

        $this->postJson('/api/absensi/approval-requests', ['nopek' => '200'] + $body)->assertStatus(403);
        $this->postJson('/api/absensi/approval-requests', ['nopek' => '100'] + $body)->assertStatus(201);
        $this->postJson('/api/absensi/approval-requests', $body)->assertStatus(201);
        $this->assertSame(['100', '100'], AttendanceRequest::pluck('nopek')->all());

        $this->actAs('admin', null);
        $this->postJson('/api/absensi/approval-requests', ['nopek' => '200'] + $body)->assertStatus(201);
    }

    public function test_others_requests_cannot_be_changed_or_deleted(): void
    {
        $other = $this->leave('200', 'Izin Sakit', '2026-12-20');
        $own = $this->leave('100', 'Izin Sakit', '2026-12-20');
        $decided = $this->leave('100', 'Izin Sakit', '2026-12-10', 'Approved');
        $url = '/api/absensi/approval-requests/';
        $body = ['type' => 'Izin Khusus', 'date_from' => '2026-12-21', 'date_to' => '2026-12-21', 'reason' => 'Ubah'];

        foreach (['pekerja', 'pengawas'] as $role) {
            $this->actAs($role, '100');
            $this->putJson($url . $other->id, $body)->assertStatus(403);
            $this->deleteJson($url . $other->id)->assertStatus(403);
        }
        $this->putJson($url . $own->id, ['nopek' => '200'] + $body)->assertStatus(403);
        $this->putJson($url . $own->id, $body)->assertOk();
        $this->deleteJson($url . $decided->id)->assertStatus(403);
        $this->deleteJson($url . $own->id)->assertStatus(204);
        $this->assertSame('Izin Sakit', $other->fresh()->type);

        $this->actAs('admin', null);
        $this->deleteJson($url . $other->id)->assertStatus(204);
    }

    public function test_nobody_decides_their_own_request(): void
    {
        $own = $this->leave('300', 'Cuti Tahunan', '2026-12-21');
        $other = $this->leave('200', 'Cuti Tahunan', '2026-12-21');

        foreach (['pengawas', 'manager'] as $role) {
            $this->actAs($role, '300');
            $this->postJson("/api/absensi/approve/{$own->id}")->assertStatus(403);
            $this->postJson("/api/absensi/reject/{$own->id}")->assertStatus(403);
        }
        $this->assertSame('Pending', $own->fresh()->status);

        $this->postJson("/api/absensi/approve/{$other->id}")->assertOk();
        $this->assertSame('Approved', $other->fresh()->status);
        $this->assertDatabaseHas('leave_quotas', ['nopek' => '200', 'leave_taken' => 1]);
    }

    public function test_small_quota_is_refused_with_the_reason(): void
    {
        LeaveQuota::create(['nopek' => '200', 'annual_quota' => 12, 'leave_taken' => 12]);
        PermitQuota::create(['nopek' => '200', 'permit_quota' => 5, 'permit_taken' => 5]);
        $leave = $this->leave('200', 'Cuti Tahunan', '2026-12-21');
        $permit = $this->leave('200', 'Izin Sakit', '2026-12-21');
        $this->actAs('manager', '300');

        $this->postJson("/api/absensi/approve/{$leave->id}")
            ->assertStatus(422)->assertExactJson(['message' => 'Kuota cuti tahunan tidak cukup. Tersisa: 0 hari.']);
        $this->postJson("/api/absensi/approve/{$permit->id}")
            ->assertStatus(422)->assertExactJson(['message' => 'Kuota izin tidak cukup. Tersisa: 0 hari.']);
        $this->assertSame(['Pending', 'Pending'], [$leave->fresh()->status, $permit->fresh()->status]);

        $this->postJson("/api/absensi/reject/{$leave->id}", ['reviewer_notes' => 'Kuota habis'])->assertOk();
        $this->assertSame('Kuota habis', $leave->fresh()->reviewer_notes);
    }

    public function test_decided_request_cannot_be_decided_again(): void
    {
        $request = $this->leave('200', 'Cuti Tahunan', '2026-12-21');
        $this->actAs('manager', '300');

        $this->postJson("/api/absensi/approve/{$request->id}")->assertOk();
        $this->postJson("/api/absensi/approve/{$request->id}")->assertStatus(409);
        $this->postJson("/api/absensi/reject/{$request->id}")->assertStatus(409);
        $this->assertSame(1, LeaveQuota::find('200')->leave_taken);
    }

    public function test_technical_details_of_a_failed_decision_stay_on_the_server(): void
    {
        $request = $this->leave('200', 'Cuti Tahunan', '2026-12-21');
        Schema::drop('leave_quotas');
        $this->actAs('manager', '300');

        $this->postJson("/api/absensi/approve/{$request->id}")
            ->assertStatus(500)->assertExactJson(['message' => 'Gagal memproses permintaan. Coba lagi nanti.']);
        $this->assertSame('Pending', $request->fresh()->status);
    }

    public function test_my_requests_show_every_status_and_the_decision(): void
    {
        $old = $this->leave('100', 'Cuti Tahunan', '2026-12-18'); // Jumat
        $old->update(['date_to' => '2026-12-21']); // Senin
        $new = $this->leave('100', 'Izin Sakit', '2026-12-22');
        $other = $this->leave('200', 'Izin Sakit', '2026-12-22');
        $this->actAs('manager', '300');
        $this->postJson("/api/absensi/approve/{$old->id}", ['reviewer_notes' => 'Silakan'])->assertOk();

        $this->actAs('pekerja', '100');
        $this->getJson('/api/leave-requests?per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.0.status', 'menunggu')
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 1, 'total' => 2, 'last_page' => 2]);
        $this->getJson('/api/leave-requests?status=disetujui')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'cuti')
            ->assertJsonPath('data.0.duration_days', 2)
            ->assertJsonPath('data.0.reviewer_name', 'Andi')
            ->assertJsonPath('data.0.review_note', 'Silakan')
            ->assertJsonPath('data.0.reviewed_at', '2026-12-16T07:20:00+07:00');
        $this->getJson('/api/leave-requests?status=lain')->assertStatus(422);
        $this->getJson("/api/leave-requests/{$new->id}")->assertOk()->assertJsonPath('data.type_label', 'Izin Sakit');
        $this->getJson("/api/leave-requests/{$other->id}")->assertStatus(404);

        // Manager tidak dapat mengirim pengajuan, jadi aplikasi harus tahu dari awal.
        $this->actAs('manager', '300');
        $this->getJson('/api/leave-requests')->assertStatus(403);
    }

    public function test_request_attachment_is_private(): void
    {
        Storage::fake('local');
        $this->actAs('pekerja', '100');
        $body = ['type' => 'Izin Sakit', 'date_from' => '2026-12-21', 'date_to' => '2026-12-21', 'reason' => 'Demam'];
        $url = '/api/absensi/approval-requests';

        $this->post($url, $body + ['attachment' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertStatus(422)->assertJsonPath('message', 'Lampiran harus berupa PDF, JPG, atau PNG.');
        $this->post($url, $body + ['attachment' => UploadedFile::fake()->create('besar.pdf', 5121, 'application/pdf')])
            ->assertStatus(422)->assertJsonPath('message', 'Ukuran lampiran paling besar 5 MB.');
        $id = $this->post($url, $body + ['attachment' => UploadedFile::fake()->create('surat dokter.pdf', 100, 'application/pdf')])
            ->assertStatus(201)->assertJsonMissingPath('attachment_path')->json('id');
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $file = "/api/leave-requests/{$id}/attachment";
        $this->getJson("/api/leave-requests/{$id}")
            ->assertJsonPath('data.attachment_name', 'surat dokter.pdf')->assertJsonPath('data.attachment_url', url($file));
        $this->get($file)->assertOk()->assertDownload('surat dokter.pdf');
        $this->actAs('pekerja', '200');
        $this->get($file)->assertStatus(404);
        $this->actAs('manager', '300');
        $this->get($file)->assertOk();

        $this->actAs('pekerja', '100');
        $this->deleteJson("{$url}/{$id}")->assertStatus(204);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // --- Pembantu ---

    private function evidence(): array
    {
        return [
            'latitude' => '0.5511', 'longitude' => '101.4616', 'accuracy' => '8.5', 'is_mocked' => '0',
            'location_recorded_at' => '2026-12-16T07:19:00+07:00', 'photo_taken_at' => '2026-12-16T00:19:30Z',
            'photo' => UploadedFile::fake()->image('presensi.jpg'),
        ];
    }

    private function user(string $role, ?string $nopek): User
    {
        static $number = 0;
        $email = User::count() === 0 ? 'andi@contoh.com' : 'user' . ++$number . '@contoh.com';

        return User::create([
            'name' => 'Andi', 'email' => $email, 'password' => 'rahasia123', 'role' => $role, 'nopek' => $nopek,
        ]);
    }

    private function actAs(string $role, ?string $nopek): void
    {
        Sanctum::actingAs($this->user($role, $nopek));
    }

    private function history(string $date)
    {
        return $this->getJson("/api/attendance/history?start_date={$date}&end_date={$date}")->assertOk();
    }

    private function assertState(string $state)
    {
        return $this->getJson('/api/attendance/today')->assertOk()->assertJsonPath('data.state', $state);
    }

    private function record(string $nopek, string $in, ?string $out = null): Absensi
    {
        return Absensi::create(['nip' => $nopek, 'clock_in_time' => $in, 'clock_out_time' => $out, 'status' => 'Tepat Waktu']);
    }

    private function leave(string $nopek, string $type, string $date, string $status = 'Pending'): AttendanceRequest
    {
        return AttendanceRequest::create([
            'nopek' => $nopek, 'employee_name' => 'X', 'type' => $type, 'reason' => 'Rahasia',
            'date_from' => $date, 'date_to' => $date, 'status' => $status,
        ]);
    }
}
