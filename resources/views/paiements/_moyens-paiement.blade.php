{{--
    Tuiles des moyens de paiement + fenêtres de saisie.
    Variables : $action (envoi Mobile Money), $montant, $minimumPartiel, $actionEspeces (facultatif)
    Logos : public/images/paiement/airtel_money.png et moov_money.png (jpg, jpeg, webp et svg acceptés aussi).
--}}
@php
    $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' fcfa';

    // Image d'un opérateur, quelle que soit son extension (null si elle n'existe pas)
    $logo = function (string $nom) {
        foreach (['png', 'jpg', 'jpeg', 'webp', 'svg'] as $extension) {
            if (file_exists(public_path("images/paiement/$nom.$extension"))) {
                return asset("images/paiement/$nom.$extension");
            }
        }
        return null;
    };

    // Téléphone du profil au format local (+24174123456 -> 074123456)
    $profil = (string) auth()->user()?->particulier?->telephone;
    $numeroProfil = str_starts_with($profil, '+241') ? '0' . ltrim(substr($profil, 4), '0') : '';

    $moyens = [
        'AIRTEL_MONEY' => ['nom' => 'Airtel Money', 'logo' => 'airtel_money', 'exemple' => '074 12 34 56',
                           'prefixes' => '074, 076, 077', 'regle' => '^07[467]\d{6}$'],
        'MOOV_MONEY'   => ['nom' => 'Moov Money', 'logo' => 'moov_money', 'exemple' => '062 12 34 56',
                           'prefixes' => '060, 062, 065, 066', 'regle' => '^06[0256]\d{6}$'],
    ];

    // Après un refus du serveur : on rouvre la fenêtre avec la saisie et le message
    $erreurServeur = $errors->first('numero_mobile')
        ?: ($errors->first('montant_partiel') ?: ($errors->first('type_paiement') ?: $errors->first('operateur')));
@endphp

<style>
    .nv-moyen { width:100%; height:100%; padding:0; overflow:hidden; background:var(--vz-card-bg); border:1px solid var(--vz-border-color); border-radius:12px; transition:.15s; }
    .nv-moyen:hover, .nv-moyen:focus-visible { border-color:var(--vz-primary); box-shadow:0 8px 22px rgba(0,0,0,.12); transform:translateY(-2px); }
    .nv-moyen-logo { height:104px; display:flex; align-items:center; justify-content:center; background:#fff; padding:14px; }
    .nv-moyen-logo img { max-height:100%; max-width:100%; object-fit:contain; }
    .nv-moyen-nom { display:block; padding:10px; border-top:1px solid var(--vz-border-color); font-weight:600; color:var(--vz-body-color); }
</style>

<div class="row row-cols-2 row-cols-md-3 g-3">
    @foreach($moyens as $code => $moyen)
        <div class="col">
            <button type="button" class="nv-moyen js-moyen" data-bs-toggle="modal" data-bs-target="#modalMobile"
                    data-code="{{ $code }}" data-nom="{{ $moyen['nom'] }}" data-logo="{{ $logo($moyen['logo']) }}"
                    data-exemple="{{ $moyen['exemple'] }}" data-prefixes="{{ $moyen['prefixes'] }}"
                    data-regle="{{ $moyen['regle'] }}">
                <span class="nv-moyen-logo">
                    @if($logo($moyen['logo']))
                        <img src="{{ $logo($moyen['logo']) }}" alt="{{ $moyen['nom'] }}">
                    @else
                        <i class="ri-smartphone-line fs-1 text-secondary"></i>
                    @endif
                </span>
                <span class="nv-moyen-nom">{{ $moyen['nom'] }}</span>
            </button>
        </div>
    @endforeach

    @isset($actionEspeces)
        <div class="col">
            <button type="button" class="nv-moyen" data-bs-toggle="modal" data-bs-target="#modalEspeces">
                <span class="nv-moyen-logo"><i class="ri-money-dollar-circle-line text-success" style="font-size:52px"></i></span>
                <span class="nv-moyen-nom">Espèces au guichet</span>
            </button>
        </div>
    @endisset
</div>

{{-- Fenêtre Mobile Money (commune à Airtel et Moov) --}}
<div class="modal fade" id="modalMobile" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ $action }}" id="formMobile" novalidate
                  data-total="{{ (int) $montant }}" data-minimum="{{ (int) $minimumPartiel }}"
                  data-profil="{{ $numeroProfil }}"
                  data-ancien-operateur="{{ old('operateur') }}"
                  data-ancien-montant="{{ old('montant_partiel') }}"
                  data-ancien-numero="{{ old('numero_mobile') }}"
                  data-erreur="{{ $erreurServeur }}">
                @csrf
                <input type="hidden" name="operateur" id="operateur">
                <input type="hidden" name="type_paiement" id="typePaiement" value="total">

                <div class="modal-header">
                    <div class="d-flex align-items-center gap-2">
                        <img id="mobileLogo" src="" alt="" class="d-none bg-white rounded" style="height:36px">
                        <h5 class="modal-title" id="mobileNom">Mobile Money</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>

                <div class="modal-body">
                    <div class="d-flex justify-content-between bg-light rounded p-3 mb-3">
                        <div><small class="text-muted d-block">Minimum à payer</small><strong>{{ $fcfa($minimumPartiel) }}</strong></div>
                        <div class="text-end"><small class="text-muted d-block">Prix de la formation</small><strong>{{ $fcfa($montant) }}</strong></div>
                    </div>

                    <label for="montantMobile" class="form-label">Montant à payer</label>
                    <div class="input-group mb-2">
                        <input type="number" step="1" name="montant_partiel" id="montantMobile" class="form-control form-control-lg">
                        <span class="input-group-text">fcfa</span>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-soft-primary btn-sm flex-fill js-montant" data-montant="{{ (int) $minimumPartiel }}">Paiement partiel</button>
                        <button type="button" class="btn btn-soft-primary btn-sm flex-fill js-montant" data-montant="{{ (int) $montant }}">Paiement total</button>
                    </div>
                    <div class="alert py-2 small mt-2 d-none" id="mobileReste"></div>

                    <label for="numeroMobile" class="form-label mt-2">Numéro de téléphone</label>
                    <input type="tel" name="numero_mobile" id="numeroMobile" inputmode="numeric" autocomplete="tel-national"
                           class="form-control form-control-lg">

                    <div class="alert alert-danger py-2 mt-3 mb-0 d-none" id="mobileErreur" role="alert"></div>
                    <p class="text-muted small mt-3 mb-0">
                        <i class="ri-lock-line me-1"></i>Vous validez le paiement sur votre téléphone avec votre code PIN.
                        L'attestation est délivrée après le paiement de la totalité.
                    </p>
                </div>

                <div class="modal-footer">
                    <button type="submit" class="btn btn-success btn-lg w-100" id="mobileValider">Confirmer le paiement</button>
                </div>
            </form>
        </div>
    </div>
</div>

@isset($actionEspeces)
    {{-- Fenêtre Espèces --}}
    <div class="modal fade" id="modalEspeces" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ $actionEspeces }}" id="formEspeces">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Espèces au guichet</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        <p>Prix de la formation : <strong>{{ $fcfa($montant) }}</strong></p>
                        <p class="mb-2">Au guichet de l'administration, vous pouvez choisir :</p>
                        <ul class="mb-3">
                            <li><strong>un paiement total</strong> : la formation est entièrement payée ;</li>
                            <li><strong>un paiement partiel</strong> : vous payez une partie maintenant et le reste plus tard.</li>
                        </ul>
                        <p class="text-muted small mb-0">
                            Votre inscription reste en attente jusqu'à la confirmation du paiement.
                            L'attestation est délivrée après le paiement de la totalité.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-success">Confirmer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endisset

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('formMobile');
        const champMontant = document.getElementById('montantMobile');
        const champNumero = document.getElementById('numeroMobile');
        const erreur = document.getElementById('mobileErreur');
        const bouton = document.getElementById('mobileValider');
        const total = Number(form.dataset.total);
        const minimum = Number(form.dataset.minimum);
        const fcfa = n => Number(n).toLocaleString('fr-FR', { maximumFractionDigits: 0 }) + ' fcfa';
        let moyen = null;   // tuile choisie

        // Même nettoyage que sur le serveur : espaces, +241, 0 oublié
        function normaliser(saisie) {
            let n = saisie.replace(/\D+/g, '');
            if (n.startsWith('00')) n = n.slice(2);
            if (n.startsWith('241') && n.length >= 11) n = n.slice(3);
            if (n.length === 8) n = '0' + n;
            return n;
        }

        function montrerErreur(message) {
            erreur.textContent = message;
            erreur.classList.toggle('d-none', !message);
        }

        // Message « paiement total / partiel » + bouton rapide sélectionné
        function majMontant() {
            const valeur = Number(champMontant.value);
            const info = document.getElementById('mobileReste');
            let texte = '';

            if (valeur === total) {
                texte = 'Paiement total : la formation sera entièrement payée.';
            } else if (valeur >= minimum && valeur < total) {
                texte = 'Paiement partiel : vous payez ' + fcfa(valeur) + ' maintenant, il restera '
                    + fcfa(total - valeur) + ' à régler.';
            }

            info.textContent = texte;
            info.classList.toggle('d-none', !texte);
            info.classList.toggle('alert-success', valeur === total);
            info.classList.toggle('alert-warning', valeur !== total);

            document.querySelectorAll('.js-montant').forEach(function (b) {
                const choisi = Number(b.dataset.montant) === valeur;
                b.classList.toggle('btn-primary', choisi);
                b.classList.toggle('btn-soft-primary', !choisi);
            });
        }

        // Prépare la fenêtre selon la tuile cliquée
        function preparer(tuile) {
            moyen = tuile.dataset;
            const retour = form.dataset.ancienOperateur === moyen.code;
            const profil = new RegExp(moyen.regle).test(form.dataset.profil) ? form.dataset.profil : '';

            document.getElementById('operateur').value = moyen.code;
            document.getElementById('mobileNom').textContent = moyen.nom;
            const logo = document.getElementById('mobileLogo');
            logo.classList.toggle('d-none', !moyen.logo);
            if (moyen.logo) logo.src = moyen.logo;

            champMontant.value = retour && form.dataset.ancienMontant ? form.dataset.ancienMontant : total;
            champNumero.value = retour ? form.dataset.ancienNumero : profil;
            champNumero.placeholder = moyen.exemple;
            montrerErreur(retour ? form.dataset.erreur : '');
            majMontant();
        }

        document.querySelectorAll('.js-moyen').forEach(function (tuile) {
            tuile.addEventListener('click', function () { preparer(tuile); });
        });

        document.querySelectorAll('.js-montant').forEach(function (b) {
            b.addEventListener('click', function () {
                champMontant.value = b.dataset.montant;
                montrerErreur('');
                majMontant();
            });
        });

        champMontant.addEventListener('input', function () { montrerErreur(''); majMontant(); });
        champNumero.addEventListener('input', function () { montrerErreur(''); });

        // Vérification avant l'envoi (le serveur vérifie aussi)
        form.addEventListener('submit', function (e) {
            const valeur = Number(champMontant.value);
            let message = '';

            if (champMontant.value === '') message = 'Indiquez la somme que vous souhaitez payer.';
            else if (!Number.isInteger(valeur)) message = 'La somme doit être un nombre entier.';
            else if (valeur < minimum) message = 'Vous devez payer au moins la moitié de la formation, soit ' + fcfa(minimum) + '.';
            else if (valeur > total) message = 'La somme ne peut pas dépasser le prix de la formation (' + fcfa(total) + ').';
            else if (!new RegExp(moyen.regle).test(normaliser(champNumero.value)))
                message = 'Saisissez un numéro ' + moyen.nom + ' (' + moyen.prefixes + ').';

            if (message) {
                e.preventDefault();
                montrerErreur(message);
                return;
            }

            document.getElementById('typePaiement').value = valeur >= total ? 'total' : 'partiel';
            bouton.disabled = true;   // évite une double demande de paiement
            bouton.textContent = 'Envoi de la demande...';
        });

        const especes = document.getElementById('formEspeces');
        if (especes) {
            especes.addEventListener('submit', function () {
                especes.querySelector('[type="submit"]').disabled = true;
            });
        }

        // Retour avec le bouton « Précédent » : on réactive les boutons
        window.addEventListener('pageshow', function () {
            bouton.disabled = false;
            bouton.textContent = 'Confirmer le paiement';
            if (especes) especes.querySelector('[type="submit"]').disabled = false;
        });

        // Refus du serveur : on rouvre la fenêtre
        if (form.dataset.erreur && form.dataset.ancienOperateur) {
            const tuile = document.querySelector('.js-moyen[data-code="' + form.dataset.ancienOperateur + '"]');
            if (tuile) tuile.click();
        }
    });
</script>