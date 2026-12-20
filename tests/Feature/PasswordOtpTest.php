<?php

namespace Tests\Feature;

use App\Mail\PasswordOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** "Lupa password" di aplikasi: minta kode, periksa kode, password baru. */
class PasswordOtpTest extends TestCase
{
    private const EMAIL = 'andi@contoh.com';
    private const WRONG = ['status' => 'error', 'message' => 'Kode salah atau sudah kedaluwarsa.'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Jangan pernah membuat tabel di database sungguhan.
        $this->assertSame(':memory:', config('database.connections.' . config('database.default') . '.database'));

        $this->artisan('migrate')->assertExitCode(0);
        $this->travelTo('2026-12-21 08:00:00');
        Mail::fake();
        $this->user = User::create([
            'name' => 'Andi', 'email' => self::EMAIL, 'password' => 'passwordLama1', 'role' => 'pekerja',
        ]);
    }

    public function test_full_flow_changes_password_and_signs_out_everywhere(): void
    {
        $oldSession = $this->user->createToken('hp')->plainTextToken;

        $this->ask(' ANDI@contoh.com ')->assertOk()->assertExactJson([
            'status' => 'success',
            'message' => 'Jika email terdaftar, kode verifikasi akan dikirim.',
            'data' => ['expires_in' => 600, 'resend_in' => 60],
        ]);
        $code = $this->sentCode();
        $token = $this->check($code)->assertOk()->assertJsonPath('data.expires_in', 600)->json('data.reset_token');
        $this->assertGreaterThanOrEqual(40, strlen($token));

        // Kode dan token tidak tersimpan dalam bentuk asli.
        $stored = json_encode(DB::table('password_otps')->get());
        $this->assertStringNotContainsString($token, $stored);

        $this->check($code)->assertStatus(422)->assertExactJson(self::WRONG); // sekali pakai
        $this->save($token)->assertOk()->assertExactJson([
            'status' => 'success', 'message' => 'Password berhasil diganti. Silakan login.',
        ]);
        $this->save($token, 'passwordLain1')->assertStatus(422);

        $this->withToken($oldSession)->getJson('/api/me')->assertStatus(401);
        $this->postJson('/api/login', ['email' => self::EMAIL, 'password' => 'passwordLama1'])->assertStatus(422);
        $this->postJson('/api/login', ['email' => self::EMAIL, 'password' => 'passwordBaru1'])->assertOk();
    }

    public function test_unknown_email_looks_the_same_but_gets_no_mail(): void
    {
        $known = $this->ask();
        $unknown = $this->ask('tidakada@contoh.com');
        $this->assertSame($known->json(), $unknown->assertOk()->json());
        Mail::assertSent(PasswordOtpMail::class, fn ($mail) => $mail->hasTo(self::EMAIL));
        Mail::assertNotSent(PasswordOtpMail::class, fn ($mail) => !$mail->hasTo(self::EMAIL));

        foreach ([self::EMAIL, 'tidakada@contoh.com'] as $email) {
            $this->ask($email)->assertStatus(429);
            for ($i = 0; $i < 4; $i++) $this->check($this->wrongCode(), $email)->assertStatus(422)->assertExactJson(self::WRONG);
            $this->check($this->wrongCode(), $email)->assertStatus(429);
        }

        // Kode yang kebetulan benar pun tidak memberi token tanpa akun.
        $this->travel(61)->seconds();
        $this->ask('tidakada@contoh.com')->assertOk();
        DB::table('password_otps')->where('email', 'tidakada@contoh.com')->update(['code_hash' => bcrypt('048213')]);
        $this->check('048213', 'tidakada@contoh.com')->assertStatus(422)->assertExactJson(self::WRONG);
    }

    public function test_invalid_input_is_422_in_indonesian(): void
    {
        foreach ([[], ['email' => ''], ['email' => 'bukan-email'], ['email' => ['a@b.c']]] as $body) {
            $this->postJson('/api/password-otp/request', $body)
                ->assertStatus(422)->assertJsonPath('message', 'Masukkan alamat email yang valid.');
        }
        foreach ([null, '12345', '12a456', ['1']] as $code) {
            $this->postJson('/api/password-otp/verify', ['email' => self::EMAIL, 'code' => $code])
                ->assertStatus(422)->assertJsonPath('message', 'Masukkan 6 digit kode dari email.');
        }
        Mail::assertNothingSent();
    }

    public function test_new_password_is_checked_without_losing_the_token(): void
    {
        $this->ask();
        $token = $this->check($this->sentCode())->json('data.reset_token');

        $this->save($token, 'pendek')->assertStatus(422)->assertJsonPath('message', 'Password minimal 8 karakter.');
        $this->save($token, 'passwordBaru1', 'berbeda123')
            ->assertStatus(422)->assertJsonPath('message', 'Konfirmasi password tidak sama.');
        $this->save('token-salah')->assertStatus(422);
        $this->save($token)->assertOk();
    }

    public function test_five_wrong_codes_cancel_the_code(): void
    {
        $this->ask();
        $code = $this->sentCode();

        for ($i = 0; $i < 4; $i++) $this->check($this->wrongCode($code))->assertStatus(422);
        $this->check($this->wrongCode($code))
            ->assertStatus(429)->assertJsonPath('message', 'Terlalu banyak percobaan. Minta kode baru.');
        $this->check($code)->assertStatus(429);

        $this->travel(61)->seconds();
        $this->ask();
        $this->check($this->sentCode())->assertOk();
    }

    public function test_code_and_token_expire_after_ten_minutes(): void
    {
        $this->ask();
        $this->travel(10)->minutes();
        $this->check($this->sentCode())->assertStatus(422)->assertExactJson(self::WRONG);

        $this->ask();
        $token = $this->check($this->sentCode())->assertOk()->json('data.reset_token');
        $this->travel(10)->minutes();
        $this->save($token)->assertStatus(422);
    }

    public function test_new_code_cancels_the_old_code_and_token(): void
    {
        $this->ask();
        $token = $this->check($this->sentCode())->json('data.reset_token');

        $this->travel(61)->seconds();
        $this->ask();
        $old = $this->sentCode();
        $this->save($token)->assertStatus(422);

        $this->travel(61)->seconds();
        do { // kode acak bisa kebetulan sama
            $this->ask()->assertOk();
            $this->travel(61)->seconds();
        } while ($this->sentCode() === $old);
        $this->check($old)->assertStatus(422);
        $this->check($this->sentCode())->assertOk();
    }

    public function test_requests_are_limited_per_minute_and_per_hour(): void
    {
        $this->ask()->assertOk();
        $this->travel(20)->seconds();
        $this->ask()->assertStatus(429)->assertHeader('Retry-After', 40)
            ->assertJsonPath('message', 'Terlalu banyak permintaan. Coba lagi dalam 40 detik.');

        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->ask()->assertOk();
        }
        $this->travel(61)->seconds();
        $response = $this->ask()->assertStatus(429);
        $this->assertStringContainsString('menit', $response->json('message'));
        $this->assertGreaterThan(60, (int) $response->headers->get('Retry-After'));

        $this->travel(1)->hours();
        $this->ask()->assertOk();
    }

    public function test_mail_failure_is_logged_without_the_code(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP mati'));
        Log::shouldReceive('error')->once()->with("Email kode OTP gagal dikirim untuk user ID {$this->user->id}: SMTP mati");

        $this->ask()->assertOk();
    }

    public function test_mail_shows_the_code_with_leading_zero(): void
    {
        $mail = new PasswordOtpMail('048213', 10);
        $mail->assertHasSubject('Kode reset password E-Presensi');
        $mail->assertSeeInHtml('048213')->assertSeeInText('048213')->assertSeeInText('10 menit');
    }

    // --- Pembantu ---

    private function ask(string $email = self::EMAIL)
    {
        return $this->postJson('/api/password-otp/request', ['email' => $email]);
    }

    private function check(string $code, string $email = self::EMAIL)
    {
        return $this->postJson('/api/password-otp/verify', ['email' => $email, 'code' => $code]);
    }

    private function save(string $token, string $password = 'passwordBaru1', ?string $confirmation = null)
    {
        return $this->postJson('/api/password-otp/reset', [
            'email' => self::EMAIL, 'reset_token' => $token,
            'password' => $password, 'password_confirmation' => $confirmation ?? $password,
        ]);
    }

    private function sentCode(): string
    {
        $mail = Mail::sent(PasswordOtpMail::class, fn ($mail) => $mail->hasTo(self::EMAIL))->last();
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $mail->code);

        return $mail->code;
    }

    private function wrongCode(?string $code = null): string
    {
        return ($code ?? $this->sentCode()) === '111111' ? '222222' : '111111';
    }
}
