<?php

namespace App\Http\Controllers;

use App\Events\DashboardUpdated;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\AdminLoginLog;
use App\Models\DocumentVerification;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class AuthController extends Controller
{
    // REGISTER — Show Form
    public function showRegister()
    {
        try {
            $this->ensureUserRegionColumnsExist();
        } catch (\Throwable) {
            // Abaikan jika koneksi DB belum aktif saat render form
        }

        return view('main_page.register.register');
    }

    // REGISTER — Process
    public function register(RegisterRequest $request)
    {
        $category = $request->input('account_category');
        $role = $request->input('role');

        // ----------------------------------------------------------
        // SIMPAN USER
        // ----------------------------------------------------------
        $this->ensureUserRegionColumnsExist();

        $user = new User;

        // Field berdasarkan category
        if ($category === 'company') {
            $user->name = $request->full_name;
            // $user->email        = $request->company_email;
            $user->company_name = $request->company_name;
            $user->position = $request->position;
            $user->industry = $request->industry;
        } else {
            $user->name = $request->name;
            $user->job_title = $request->job_title;
        }

        $formattedAddress = implode(', ', array_filter([
            trim((string) $request->input('address')),
            $request->filled('district') ? 'Kec. '.trim((string) $request->input('district')) : null,
            trim((string) $request->input('regency')),
            $request->filled('province') ? 'Prov. '.trim((string) $request->input('province')) : null,
            trim((string) $request->input('country', 'Indonesia'))
                .($request->filled('postal_code') ? ' '.trim((string) $request->input('postal_code')) : ''),
        ]));

        // Field bersama
        $user->email = $request->email;
        $user->password = Hash::make($request->password);
        $user->role = $role;
        $user->account_category = $category;
        $user->phone = $request->phone;
        $user->country = $request->country;
        $user->province = $request->province;
        $user->regency = $request->regency;
        $user->district = $request->district;
        $user->postal_code = $request->postal_code;
        $user->address = $formattedAddress;
        $user->status = 'pending'; // Akun menunggu verifikasi admin

        // ----------------------------------------------------------
        // 5. FOTO PROFIL (base64 dari cropper, optional)
        // ----------------------------------------------------------
        if ($request->filled('profile_photo')) {
            $photoPath = $this->saveBase64Image(
                $request->input('profile_photo'),
                'profile_photos'
            );
            $user->profile_photo = $photoPath;
        }

        $user->save();

        // ----------------------------------------------------------
        // 6. UPLOAD DOKUMEN
        // ----------------------------------------------------------
        $documents = [];

        // NPWP — semua pengguna
        if ($request->hasFile('npwp')) {
            $documents['npwp'] = $this->uploadDocument($request->file('npwp'), $user->id, 'npwp');
        }

        // Company-only documents
        if ($category === 'company') {
            if ($request->hasFile('akta')) {
                $documents['akta'] = $this->uploadDocument($request->file('akta'), $user->id, 'akta');
            }
            if ($request->hasFile('nib')) {
                $documents['nib'] = $this->uploadDocument($request->file('nib'), $user->id, 'nib');
            }
            if ($request->hasFile('iso')) {
                $documents['iso'] = $this->uploadDocument($request->file('iso'), $user->id, 'iso');
            }
        }

        // Simpan path dokumen sebagai JSON di kolom documents
        if (! empty($documents)) {
            $user->documents = $documents;
            $user->save();

            foreach ($documents as $type => $path) {
                DocumentVerification::updateOrCreate(
                    ['user_id' => $user->id, 'document_type' => $type],
                    ['document_path' => $path, 'status' => 'pending']
                );
            }
        }

        // ----------------------------------------------------------
        // 7. BROADCAST & REDIRECT
        // ----------------------------------------------------------
        DashboardUpdated::dispatch([
            'type' => 'new_user',
            'message' => 'Pengguna baru mendaftar: '.$user->name,
        ]);

        return redirect()->route('login')->with('success', 'Akun berhasil dibuat! Akun Anda sedang menunggu verifikasi admin dalam 1-2 hari kerja.');
    }

    // LOGIN — Show Form
    public function showLogin()
    {
        return view('main_page.login.login');
    }

    // LOGIN — Process
    public function login(LoginRequest $request)
    {
        if (Auth::attempt($request->validated())) {
            $request->session()->regenerate();

            /** @var User $user */
            $user = Auth::user();
            if ($user->isSuspended()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'loginError' => 'Akun Anda sedang dinonaktifkan. Hubungi super admin.',
                ])->onlyInput('email');
            }

            if ($user->isAdministrator()) {
                $loginLog = AdminLoginLog::create([
                    'admin_id' => $user->id,
                    'session_id' => $request->session()->getId(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'logged_in_at' => now(),
                ]);
                $request->session()->put('admin_login_log_id', $loginLog->id);
            }

            // Hapus intended dashboard path agar admin diarahkan ke panel administrasi.
            $intended = $request->session()->get('url.intended');
            if ($intended && in_array(parse_url($intended, PHP_URL_PATH), ['/dashboard', '/dashboard/'], true)) {
                $request->session()->forget('url.intended');
            }

            return redirect()->intended(match (Auth::user()->role) {
                'admin', 'auditor', 'super_admin' => route('admin.dashboard'),
                default => route('dashboard'),
            });
        }

        return back()->withErrors(['loginError' => 'Email atau password tidak sesuai.'])->onlyInput('email');
    }

    // LOGOUT
    public function logout(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();
        if ($user?->isAdministrator()) {
            AdminLoginLog::query()
                ->where('admin_id', $user->id)
                ->whereKey($request->session()->get('admin_login_log_id'))
                ->whereNull('logged_out_at')
                ->first()
                ?->update(['logged_out_at' => now()]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Berhasil logout.');
    }

    // HELPER: Upload dokumen ke storage
    private function uploadDocument($file, int $userId, string $docType): string
    {
        $extension = $file->getClientOriginalExtension();
        $fileName = "{$docType}_{$userId}_".time().".{$extension}";
        $path = $file->storeAs("documents/{$userId}", $fileName, 'private');

        return $path;
    }

    // HELPER: Simpan foto profil dari base64 (Cropper.js output)
    private function saveBase64Image(string $base64String, string $folder): string
    {
        if (! str_contains($base64String, ',')) {
            return '';
        }

        [$meta, $data] = explode(',', $base64String, 2);

        // Tentukan ekstensi dari meta
        $extension = 'jpg';
        if (str_contains($meta, 'png')) {
            $extension = 'png';
        } elseif (str_contains($meta, 'webp')) {
            $extension = 'webp';
        }

        $decoded = base64_decode($data);
        $fileName = uniqid('photo_', true).'.'.$extension;
        $path = "{$folder}/{$fileName}";

        Storage::disk('public')->put($path, $decoded);

        return $path;
    }

    private function ensureUserRegionColumnsExist(): void
    {
        if (Schema::hasColumn('users', 'country') && Schema::hasColumn('users', 'postal_code')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'country')) {
                $table->string('country', 100)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'province')) {
                $table->string('province', 100)->nullable()->after('country');
            }
            if (! Schema::hasColumn('users', 'regency')) {
                $table->string('regency', 100)->nullable()->after('province');
            }
            if (! Schema::hasColumn('users', 'district')) {
                $table->string('district', 100)->nullable()->after('regency');
            }
            if (! Schema::hasColumn('users', 'postal_code')) {
                $table->string('postal_code', 10)->nullable()->after('district');
            }
        });
    }
}
