<?php
// app/Http/Controllers/Api/LocationController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use App\Traits\LogsActivity; // <<< TAMBAHKAN

class LocationController extends Controller
{
    use LogsActivity; // <<< GUNAKAN TRAIT

    // Titik dan radius lokasi kerja untuk absen dari aplikasi. Boleh kosong.
    private const AREA_RULES = [
        'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
        'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
        'radius_meters' => 'sometimes|required|integer|between:50,5000',
    ];
    private const AREA_MESSAGES = [
        'latitude.*' => 'Latitude harus angka antara -90 dan 90, dan diisi bersama longitude.',
        'longitude.*' => 'Longitude harus angka antara -180 dan 180, dan diisi bersama latitude.',
        'radius_meters.*' => 'Radius harus antara 50 dan 5000 meter.',
    ];

    // GET /api/settings/locations (DIBIARKAN SAMA)
    public function index()
    {
        try {
             $locations = Location::all(['id', 'name', 'address', 'latitude', 'longitude', 'radius_meters']);
             return response()->json($locations);
        } catch (\Exception $e) {
            Log::error("Location Fetch Critical Error: " . $e->getMessage() . " di baris " . $e->getLine());
            return response()->json(['message' => 'Gagal memuat lokasi. Error kritis di server.'], 500);
        }
    }

    // POST /api/settings/locations
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
        ] + self::AREA_RULES, self::AREA_MESSAGES);

        $location = Location::create($validated);

        // --- LOG AKTIVITAS ---
        $this->logActivity('CREATE', "Menambah lokasi baru: {$location->name}", 'Lokasi');
        // ---------------------

        return response()->json([
            'message' => 'Lokasi berhasil ditambahkan',
            'data' => $location
        ], 201);
    }

    // PUT/PATCH /api/settings/locations/{id}
    public function update(Request $request, $id)
    {
        try {
            $location = Location::findOrFail($id);
            $oldName = $location->name;

            $request->validate([
                 'name' => 'required|string|max:255',
                 'address' => 'nullable|string',
                 // Tambahkan rule unique jika kolom name harus unik
                 // 'name' => ['required', Rule::unique('locations')->ignore($id)],
            ] + self::AREA_RULES, self::AREA_MESSAGES);

            $location->update($request->all());

            // --- LOG AKTIVITAS ---
            $this->logActivity('UPDATE', "Memperbarui lokasi: {$oldName} menjadi {$location->name}", 'Lokasi');
            // ---------------------

            return response()->json(['message' => 'Data lokasi berhasil diperbarui!']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // 422 dengan pesan per kolom
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['message' => 'Lokasi tidak ditemukan.'], 404);
        } catch (\Exception $e) {
            Log::error("Location Update Error: " . $e->getMessage());
            return response()->json(['message' => 'Gagal memperbarui data.'], 500);
        }
    }

    // DELETE /api/settings/locations/{id}
    public function destroy($id)
    {
        try {
            $location = Location::findOrFail($id);
            $locationName = $location->name;
            $location->delete();

            // --- LOG AKTIVITAS ---
            $this->logActivity('DELETE', "Menghapus lokasi: {$locationName}", 'Lokasi');
            // ---------------------

            return response()->json(['message' => 'Lokasi berhasil dihapus!']);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
             return response()->json(['message' => 'Lokasi tidak ditemukan.'], 404);
        } catch (\Exception $e) {
            Log::error("Location Delete Error: " . $e->getMessage());
            return response()->json(['message' => 'Gagal menghapus data.'], 500);
        }
    }
}
