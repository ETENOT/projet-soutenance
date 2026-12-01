@extends('layouts.auth-split')

@section('title')
    {{ __('Finaliser votre inscription') }}
@endsection

@section('titre_visuel', 'Bienvenue sur NEO VISION')
@section('texte_visuel', 'Plus qu\'une étape : complétez votre profil pour créer votre compte.')

{{--
    Page affichée après « Continuer avec Google » quand aucun compte n'existe encore
    pour cette adresse e-mail. Google fournit le nom et l'e-mail ; comme sur la page d'inscription,
    l'utilisateur choisit son rôle (Particulier ou Entreprise) et complète les champs de ce rôle.
    L'adresse e-mail est déjà vérifiée par Google (pas de code à 6 chiffres).
    Même gabarit que la connexion et l'inscription (layouts/auth-split.blade.php).
    Variables : $google = ['google_id', 'name', 'email'] (session, voir GoogleController)
                $roleVerrouille = quiz visiteur en attente avec cette adresse -> rôle « Particulier » imposé.
--}}

@section('formulaire')

    <h2 class="fw-bold mb-1">{{ __('Finaliser votre inscription') }}</h2>
    <p class="text-muted mb-4">
        {{ __('Votre compte Google est reconnu. Indiquez si vous êtes un particulier ou une entreprise, puis complétez votre profil.') }}
    </p>

    <div>
        {{-- needs-validation + novalidate : validation Bootstrap de Velzon
             (form-validation.init.js), comme sur la page d'inscription --}}
        <form method="POST" action="{{ route('google.store') }}"
              class="needs-validation" novalidate>
            @csrf

            {{-- Nom proposé par Google, modifiable --}}
            <div class="mb-3">
                <label for="name" class="form-label">Nom et prénom complet <span class="text-danger">*</span></label>
                <input type="text" name="name" id="name" required
                       class="form-control @error('name') is-invalid @enderror"
                       value="{{ old('name', $google['name']) }}">
                <div class="invalid-feedback">
                    @error('name') <strong>{{ $message }}</strong> @else Veuillez saisir votre nom et prénom. @enderror
                </div>
            </div>

            {{-- E-mail du compte Google : affiché grisé, jamais envoyé
                 (le serveur le reprend dans la session, il ne peut donc pas être modifié) --}}
            <div class="mb-3">
                <label for="email" class="form-label">Adresse e-mail</label>
                <input type="email" id="email" class="form-control bg-light"
                       value="{{ $google['email'] }}" disabled>
                <div class="form-text">
                    <i class="ri-shield-check-line text-success me-1"></i>Adresse vérifiée par Google.
                </div>
            </div>

            {{-- Rôle : mêmes options que la page d'inscription (register.blade.php).
                 Il décide quel bloc ci-dessous est affiché et actif (toggleRoleFields()). --}}
            <div class="mb-3">
                <label for="role" class="form-label">Vous êtes <span class="text-danger">*</span></label>
                @if ($roleVerrouille)
                    <input type="hidden" name="role" value="particulier">
                @endif
                <select id="role" name="role" required onchange="toggleRoleFields()"
                        class="form-select @error('role') is-invalid @enderror"
                        @disabled($roleVerrouille)>
                    <option value="particulier" @selected(old('role', 'particulier') === 'particulier')>Particulier</option>
                    <option value="entreprise" @selected(old('role') === 'entreprise')>Entreprise</option>
                </select>
                @if ($roleVerrouille)
                    <div class="form-text">Vous avez passé un quiz avec cette adresse : le compte est créé en tant que particulier pour retrouver votre résultat.</div>
                @endif
                @error('role')
                    <div class="invalid-feedback"><strong>{{ $message }}</strong></div>
                @enderror
            </div>

            {{-- ===== Bloc « particulier » (actif par défaut) ===== --}}
            <div id="particulier-fields">

            {{-- Téléphone : même sélecteur d'indicatif que l'inscription classique.
                 Le champ visible n'a pas de "name" : intl-tel-input envoie un champ caché
                 "telephone" au format international (ex. +24177123456). --}}
            <div class="mb-3">
                <label for="telephone" class="form-label">Téléphone <span class="text-danger">*</span></label><br>
                <input type="tel" id="telephone" required
                       class="form-control @error('telephone') is-invalid @enderror">
                <div class="invalid-feedback">
                    @error('telephone')
                        <strong>{{ $message }}</strong>
                    @else
                        Veuillez entrer un numéro de téléphone valide pour le pays sélectionné.
                    @enderror
                </div>
            </div>

            {{-- Date de naissance : facultative, comme à l'inscription classique --}}
            <div class="mb-3">
                <label for="date_de_naissance" class="form-label">Date de naissance</label>
                <input type="date" name="date_de_naissance" id="date_de_naissance"
                       max="{{ today()->subDay()->toDateString() }}"
                       class="form-control @error('date_de_naissance') is-invalid @enderror"
                       value="{{ old('date_de_naissance') }}">
                @error('date_de_naissance')
                    <div class="invalid-feedback"><strong>{{ $message }}</strong></div>
                @enderror
            </div>

            </div>

            {{-- ===== Bloc « entreprise » : masqué ET désactivé tant que « Entreprise » n'est pas choisi
                 (un champ disabled n'est ni envoyé ni vérifié par le navigateur) ===== --}}
            <div id="entreprise-fields" class="d-none">
                <div class="mb-3">
                    <label for="raison_sociale" class="form-label">Raison sociale <span class="text-danger">*</span></label>
                    <input type="text" name="raison_sociale" id="raison_sociale" required disabled
                           class="form-control @error('raison_sociale') is-invalid @enderror"
                           value="{{ old('raison_sociale') }}" placeholder="Entrez la raison sociale">
                    <div class="invalid-feedback">
                        @error('raison_sociale') <strong>{{ $message }}</strong> @else Veuillez saisir la raison sociale. @enderror
                    </div>
                </div>

                <div class="mb-3">
                    <label for="adresse" class="form-label">Siège social <span class="text-danger">*</span></label>
                    <input type="text" name="adresse" id="adresse" required disabled
                           class="form-control @error('adresse') is-invalid @enderror"
                           value="{{ old('adresse') }}" placeholder="Entrez le siège social">
                    <div class="invalid-feedback">
                        @error('adresse') <strong>{{ $message }}</strong> @else Veuillez saisir le siège social. @enderror
                    </div>
                </div>

                {{-- Même principe que le téléphone : champ caché "contact_principal" au format international --}}
                <div class="mb-3">
                    <label for="contact_principal" class="form-label">Contact principal <span class="text-danger">*</span></label><br>
                    <input type="tel" id="contact_principal" required disabled
                           class="form-control @error('contact_principal') is-invalid @enderror">
                    <div class="invalid-feedback">
                        @error('contact_principal')
                            <strong>{{ $message }}</strong>
                        @else
                            Veuillez entrer un numéro de contact valide pour le pays sélectionné.
                        @enderror
                    </div>
                </div>

                <div class="mb-3">
                    <label for="secteur_activite" class="form-label">Secteur d'activité</label>
                    <input type="text" name="secteur_activite" id="secteur_activite" disabled
                           class="form-control @error('secteur_activite') is-invalid @enderror"
                           value="{{ old('secteur_activite') }}" placeholder="Entrez le secteur d'activité">
                    @error('secteur_activite')
                        <div class="invalid-feedback"><strong>{{ $message }}</strong></div>
                    @enderror
                </div>
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-success w-100">
                    {{ __('Créer mon compte') }}
                </button>
            </div>
        </form>

        {{-- Abandon : on oublie l'identité Google et on revient à la connexion --}}
        <form method="POST" action="{{ route('google.annuler') }}" class="mt-2">
            @csrf
            <button type="submit" class="btn btn-link w-100 text-muted">
                {{ __('Annuler') }}
            </button>
        </form>
   @include('partials.footer-auth')
    </div>

@endsection

@section('css')
    {{-- Styles du sélecteur de pays d'intl-tel-input (comme register.blade.php) --}}
    <link rel="stylesheet" href="{{ URL::asset('build/libs/intl-tel-input/css/intlTelInput.min.css') }}">
@endsection

@section('script')
    <script src="{{ URL::asset('build/js/pages/form-validation.init.js') }}"></script>
    <script src="{{ URL::asset('build/libs/intl-tel-input/js/intlTelInputWithUtils.min.js') }}"></script>

    <script>
        // Même fonctionnement que la page d'inscription (register.blade.php) :
        // deux champs téléphone (particulier / entreprise) et affichage selon le rôle choisi.

        // Liste des pays au format « Nom drapeau +indicatif »
        function formaterListePays() {
            document.querySelectorAll('.iti__country-list li.iti__country:not([data-format-ok])').forEach(function (li) {
                const drapeau = li.querySelector(':scope > .iti__flag');
                const nom = li.querySelector(':scope > .iti__country-name');
                const indicatif = nom ? nom.querySelector('.iti__dial-code') : null;
                if (!drapeau || !indicatif) return;
                indicatif.textContent = '+' + li.dataset.dialCode;
                nom.after(drapeau);
                drapeau.after(indicatif);
                li.dataset.formatOk = '1';
            });
        }

        function setupPhoneField(id, ancien) {
            const champ = document.getElementById(id);

            const iti = window.intlTelInput(champ, {
                initialCountry: 'ga',              // Gabon par défaut
                countryOrder: ['ga', 'fr'],        // Gabon et France en haut de la liste
                countryNameLocale: 'fr',           // noms de pays en français
                separateDialCode: true,            // indicatif affiché à côté du drapeau
                strictMode: true,                  // chiffres uniquement, longueur du pays
                // À l'envoi : champ caché name="{id}" avec le numéro international complet
                hiddenInputs: () => ({ phone: id }),
            });

            // Retour après une erreur : on remet le numéro saisi
            if (ancien) iti.setNumber(ancien);

            // Numéro invalide pour le pays choisi -> envoi bloqué et message affiché
            function verifier() {
                if (champ.disabled || champ.value.trim() === '') { champ.setCustomValidity(''); return; }
                champ.setCustomValidity(iti.isValidNumber() === false ? 'Numéro invalide pour le pays sélectionné.' : '');
            }
            champ.addEventListener('input', verifier);
            champ.addEventListener('countrychange', verifier);
            champ.addEventListener('open:countrydropdown', formaterListePays);

            return { iti, verifier };
        }

        const champTelephone = setupPhoneField('telephone', @json(old('telephone')));
        const champContact = setupPhoneField('contact_principal', @json(old('contact_principal')));

        // Affiche le bloc du rôle choisi et désactive les champs de l'autre bloc
        // (un champ désactivé n'est ni envoyé ni vérifié, même s'il est "required")
        function toggleRoleFields() {
            const estParticulier = document.getElementById('role').value === 'particulier';
            const blocParticulier = document.getElementById('particulier-fields');
            const blocEntreprise = document.getElementById('entreprise-fields');

            blocParticulier.classList.toggle('d-none', !estParticulier);
            blocEntreprise.classList.toggle('d-none', estParticulier);

            blocParticulier.querySelectorAll('input:not(#telephone)').forEach(function (champ) { champ.disabled = !estParticulier; });
            blocEntreprise.querySelectorAll('input:not(#contact_principal)').forEach(function (champ) { champ.disabled = estParticulier; });

            // iti.setDisabled() désactive aussi le bouton drapeau
            champTelephone.iti.setDisabled(!estParticulier);
            champTelephone.verifier();
            champContact.iti.setDisabled(estParticulier);
            champContact.verifier();
        }

        // État correct dès le chargement (ex. formulaire réaffiché avec « Entreprise » après une erreur)
        document.addEventListener('DOMContentLoaded', toggleRoleFields);
    </script>
@endsection