@extends('main_page.admin-panel.layout')

@section('title', 'Detail Proyek')
@section('page-title', 'Pemeriksaan Proyek')

@section('content')
<div class="admin-grid">
    <section class="panel">
        <img class="project-review-image" src="{{ $project->image_url }}" alt="{{ $project->name }}">
        <span class="status {{ $project->verification_status }}">{{ str_replace('_', ' ', $project->verification_status) }}</span>
        <h2 class="detail-title">{{ $project->name }}</h2>
        <p class="muted">{{ $project->company_name }} · {{ $project->location }}</p>
        <dl class="detail-list">
            <div><dt>Pengembang / Perusahaan</dt><dd>{{ $project->company_name }}</dd></div>
            <div><dt>Kategori</dt><dd>{{ $project->category }}</dd></div>
            <div><dt>Standar</dt><dd>{{ $project->standard ?? '-' }}</dd></div>
            <div><dt>Harga</dt><dd>{{ $project->price_formatted }}</dd></div>
            <div><dt>Kode Proyek</dt><dd>{{ $project->project_code ?? '-' }}</dd></div>
            <div><dt>Vintage</dt><dd>{{ $project->vintage_year ?? '-' }}</dd></div>
            <div><dt>Durasi</dt><dd>{{ $project->duration_months ? $project->duration_months.' bulan' : '-' }}</dd></div>
        </dl>
        <h3>Deskripsi</h3><p>{{ $project->description ?? '-' }}</p>
        <h3>Metodologi</h3><p>{{ $project->methodology ?? '-' }}</p>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="panel-kicker">Berkas proyek</span><h2>Dokumen Proyek</h2></div></div>
        <div class="document-list">
            @forelse($documents as $document)
                <article class="document-card">
                    <div class="document-head">
                        <div class="list-icon"><i class="fas fa-file-lines"></i></div>
                        <div class="grow">
                            <strong>{{ $document->display_type }}</strong>
                            <span>{{ basename($document->document_path) }}</span>
                        </div>
                        <span class="status {{ $document->status }}">{{ str_replace('_', ' ', $document->status) }}</span>
                    </div>
                    <a href="{{ route('admin.documents.download', $document) }}" class="btn btn-light btn-sm">
                        <i class="fas fa-download"></i> Unduh dokumen
                    </a>
                    @if($document->notes)
                        <p class="muted" style="margin: 10px 0 0;">{{ $document->notes }}</p>
                    @endif
                </article>
            @empty
                <div class="empty-state">Belum ada dokumen proyek yang tersimpan.</div>
            @endforelse
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="panel-kicker">Keputusan admin</span><h2>Verifikasi Proyek</h2></div></div>
        <form method="POST" action="{{ route('admin.projects.update', $project) }}" class="review-form">
            @csrf @method('PATCH')
            <label>Status verifikasi</label>
            <select name="verification_status" required>
                @foreach(['pending' => 'Menunggu', 'approved' => 'Setujui', 'revision_required' => 'Minta Revisi', 'rejected' => 'Tolak'] as $value => $label)
                    <option value="{{ $value }}" @selected($project->verification_status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <label>Catatan admin</label>
            <textarea name="notes" rows="7" placeholder="Wajib untuk penolakan atau permintaan revisi">{{ old('notes', $project->admin_notes) }}</textarea>
            <button class="btn btn-primary">Simpan Keputusan</button>
        </form>
    </section>
</div>
@endsection
