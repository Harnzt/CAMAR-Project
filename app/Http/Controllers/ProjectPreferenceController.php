<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProjectPreferenceRequest;
use App\Models\UserProjectPreference;
use Illuminate\Http\RedirectResponse;

class ProjectPreferenceController extends Controller
{
    /**
     * Simpan/perbarui preferensi kriteria SAW milik buyer.
     * Setelah disimpan, halaman rekomendasi langsung menampilkan
     * ranking hasil dari bobot baru (re-ranking).
     */
    public function update(UpdateProjectPreferenceRequest $request): RedirectResponse
    {
        $importance = $request->validated('importance');

        UserProjectPreference::updateOrCreate(
            ['user_id' => $request->user()->id],
            ['importance' => $importance],
        );

        $category = $request->input('category');

        $target = $category
            ? route('projects.index', ['category' => $category])
            : route('projects.index');

        return redirect($target)->with('preference_updated', true);
    }
}
