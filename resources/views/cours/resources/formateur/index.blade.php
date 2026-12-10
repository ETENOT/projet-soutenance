@extends('layouts.master')

@section('title')
    Supports de cours — {{ $cours->titre }}
@endsection

@section('content')
    @component('components.breadcrumb')
        @slot('li_1')
            <a href="{{ route('classes.formateur.index') }}">Mes classes</a>
        @endslot
        @slot('title')
            Supports de cours
        @endslot
    @endcomponent

    <div class="container-fluid pb-4">

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h6 class="fw-semibold mb-0"><i class="ri-book-open-line text-primary me-1"></i>{{ $cours->titre }}</h6>
            <button type="button" class="btn btn-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#modalSupport">
                <i class="ri-upload-2-line me-1"></i>Déposer un support
            </button>
        </div>

        <div class="card border shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 table-liste">
                    <thead>
                        <tr class="table-light">
                            <th>Titre</th>
                            <th>Type</th>
                            <th>Taille</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($resources as $resource)
                            <tr>
                                <td class="fw-medium cellule-tronquee-fixe" title="{{ $resource->titre }}">{{ $resource->titre }}</td>
                                <td>
                                    {{ ['video' => 'Vidéo', 'lien' => 'Lien'][$resource->type] ?? 'Document' }}
                                    @if ($resource->extension) · {{ strtoupper($resource->extension) }} @endif
                                </td>
                                <td>{{ $resource->taille_lisible ?: '—' }}</td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-1">
                                        <a href="{{ route('cours.resources.voir', [$cours, $resource]) }}" target="_blank"
                                           class="btn btn-sm btn-soft-primary" title="Consulter">
                                            <i class="ri-eye-line"></i>
                                        </a>
                                        @if ($resource->chemin)
                                            <a href="{{ route('cours.resources.download', [$cours, $resource]) }}"
                                               class="btn btn-sm btn-soft-secondary" title="Télécharger">
                                                <i class="ri-download-line"></i>
                                            </a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-5">
                                    <i class="ri-folder-open-line display-5 d-block mb-2"></i>
                                    Aucun support pour ce cours.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ===== Fenêtre : déposer un support ===== --}}
    <div class="modal fade" id="modalSupport" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                {{-- Même contrôleur que l'admin (CoursResourceController::store) : mêmes types et mêmes limites --}}
                <form method="POST" action="{{ route('cours.resources.formateur.store', $cours) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Déposer un support</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="titre" class="form-label">Titre</label>
                            <input type="text" name="titre" id="titre" class="form-control"
                                   value="{{ old('titre') }}" placeholder="Ex : Support du module 1" required>
                        </div>

                        <div class="mb-3">
                            <label for="type" class="form-label">Type</label>
                            <select name="type" id="type" class="form-select" required>
                                <option value="fichier" @selected(old('type', 'fichier') === 'fichier')>Document</option>
                                <option value="video" @selected(old('type') === 'video')>Vidéo</option>
                                <option value="lien" @selected(old('type') === 'lien')>Lien</option>
                            </select>
                        </div>

                        {{-- Vidéo : fichier importé OU lien externe (le contrôleur exige ce choix) --}}
                        <div class="mb-3 d-none" id="blocSource">
                            <label for="video_source" class="form-label">Source de la vidéo</label>
                            <select name="video_source" id="video_source" class="form-select">
                                <option value="upload" @selected(old('video_source', 'upload') === 'upload')>Importer un fichier</option>
                                <option value="url" @selected(old('video_source') === 'url')>Lien externe (YouTube, Vimeo…)</option>
                            </select>
                        </div>

                        <div class="mb-3" id="blocFichier">
                            <label for="fichier" class="form-label">Fichier</label>
                            <input type="file" name="fichier" id="fichier" class="form-control"
                                   data-extensions="{{ implode(',', \App\Http\Controllers\CoursResourceController::EXTENSIONS_DOCUMENTS) }}">
                            <div class="form-text" id="aideFichier">PDF, Word, PowerPoint, Excel, JPG ou PNG</div>
                        </div>

                        <div class="mb-0 d-none" id="blocUrl">
                            <label for="url" class="form-label">URL</label>
                            <input type="url" name="url" id="url" class="form-control"
                                   value="{{ old('url') }}" placeholder="https://...">
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="ri-upload-2-line me-1"></i>Déposer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Affiche seulement les champs utiles selon le type choisi (document / vidéo / lien).
        document.addEventListener('DOMContentLoaded', function () {
            const type = document.getElementById('type');
            const source = document.getElementById('video_source');
            const blocSource = document.getElementById('blocSource');
            const blocFichier = document.getElementById('blocFichier');
            const blocUrl = document.getElementById('blocUrl');
            const aide = document.getElementById('aideFichier');
            const fichier = document.getElementById('fichier');
            const extensionsDocuments = @json(\App\Http\Controllers\CoursResourceController::EXTENSIONS_DOCUMENTS);
            const extensionsVideos = @json(\App\Http\Controllers\CoursResourceController::EXTENSIONS_VIDEOS);

            function maj() {
                const t = type.value;
                const videoUrl = t === 'video' && source.value === 'url';

                blocSource.classList.toggle('d-none', t !== 'video');
                // Un fichier est demandé pour un document ou une vidéo importée ; une URL pour un lien ou une vidéo externe
                blocFichier.classList.toggle('d-none', !(t === 'fichier' || (t === 'video' && !videoUrl)));
                blocUrl.classList.toggle('d-none', !(t === 'lien' || videoUrl));
                aide.textContent = t === 'video'
                    ? 'MP4, WebM, OGG, MOV, AVI ou MKV'
                    : 'PDF, Word, PowerPoint, Excel, JPG ou PNG';

                // Extensions acceptées selon le type (mêmes listes que CoursResourceController) ;
                // un fichier déjà choisi qui ne convient plus au nouveau type est refusé (notification) et retiré
                const extensions = t === 'video' ? extensionsVideos : extensionsDocuments;
                fichier.dataset.extensions = extensions.join(',');
                fichier.accept = extensions.map(e => '.' + e).join(',');
                if (fichier.files.length && window.verifierFichier) window.verifierFichier(fichier);
            }

            type.addEventListener('change', maj);
            source.addEventListener('change', maj);
            maj();

            // Dépôt refusé par le serveur : la fenêtre se rouvre avec la saisie conservée
            @if ($errors->any())
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalSupport')).show();
            @endif
        });
    </script>
@endsection