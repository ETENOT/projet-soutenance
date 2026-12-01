{{--
    Prix d'un cours pour un tarif, avec la promotion éventuelle (prix d'origine barré + prix promotionnel).
    Paramètres : $cours, $tarif ('particulier' ou 'entreprise')
--}}
@if ($cours->promoPourcentage() > 0)
    <span class="text-muted text-decoration-line-through fs-6 fw-normal me-1">{{ number_format($cours->prixCatalogue($tarif), 0, ',', ' ') }}</span>{{ number_format($cours->prixAvecPromo($tarif), 0, ',', ' ') }} FCFA
@else
    {{ number_format($cours->prixCatalogue($tarif), 0, ',', ' ') }} FCFA
@endif