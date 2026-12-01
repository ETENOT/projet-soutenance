@extends('layouts.master')

@section('title')
Droits de {{ $admin->name }}
@endsection

@section('content')

@component('components.breadcrumb')
    @slot('li_1')
        <a href="{{ route('admin.droits.index') }}">Droits d'accès</a>
    @endslot

    @slot('title')
        {{ $admin->name }}
    @endslot
@endcomponent

@php
    $niveaux = ['aucun' => ['Aucun', 'secondary'], 'lecture' => ['Lecture', 'info'], 'gestion' => ['Gestion', 'success']];
@endphp

<form method="POST" action="{{ route('admin.droits.update', $admin) }}" id="form-droits">
    @csrf
    @method('PUT')

    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-1">{{ $admin->name }}</h5>
            <p class="text-muted mb-0">{{ $admin->email }} · {{ $admin->libelleProfilAdmin() }}</p>
        </div>

        <div class="card-body">

            {{-- Remplissage rapide : rien n'est enregistré tant qu'on n'a pas validé --}}
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <span class="text-muted">Tout mettre sur :</span>
                @foreach ($niveaux as $valeur => [$libelle, $couleur])
                    <button type="button" class="btn btn-sm btn-soft-{{ $couleur }} js-tout" data-niveau="{{ $valeur }}">
                        {{ $libelle }}
                    </button>
                @endforeach
            </div>

            <p class="small text-muted">
                <strong>Aucun</strong> : le module est caché.
                <strong>Lecture</strong> : consulter seulement.
                <strong>Gestion</strong> : créer, modifier et supprimer.
            </p>

            @foreach ($groupes as $groupe => $cles)
                <h6 class="text-uppercase text-muted border-bottom pb-2 mt-4">{{ $groupe }}</h6>

                @foreach ($cles as $cle)
                    @php $choisi = old("droits.{$cle}", $admin->niveauDroit($cle)); @endphp
                    <div class="row align-items-center g-2 py-2">
                        <div class="col-md-6">{{ $modules[$cle] }}</div>
                        <div class="col-md-6 text-md-end">
                            <div class="btn-group" role="group" aria-label="{{ $modules[$cle] }}">
                                @foreach ($niveaux as $valeur => [$libelle, $couleur])
                                    <input type="radio" class="btn-check" name="droits[{{ $cle }}]"
                                           id="droit-{{ $cle }}-{{ $valeur }}" value="{{ $valeur }}"
                                           data-module="{{ $cle }}" @checked($choisi === $valeur)>
                                    <label class="btn btn-sm btn-outline-{{ $couleur }}"
                                           for="droit-{{ $cle }}-{{ $valeur }}">{{ $libelle }}</label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            @endforeach
        </div>

        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('admin.droits.index') }}" class="btn btn-light">Annuler</a>
            <button type="submit" class="btn btn-primary">Enregistrer les droits</button>
        </div>
    </div>
</form>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Coche le même niveau sur tous les modules
        document.querySelectorAll('.js-tout').forEach(function (bouton) {
            bouton.addEventListener('click', function () {
                document.querySelectorAll('#form-droits input[value="' + bouton.dataset.niveau + '"]')
                    .forEach(function (radio) { radio.checked = true; });
            });
        });
    });
</script>

@endsection