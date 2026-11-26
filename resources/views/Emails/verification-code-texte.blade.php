{{-- Version texte brut de l'e-mail du code de vérification --}}
Bonjour {!! $name !!},

Merci de votre inscription. Voici votre code de vérification pour confirmer votre adresse e-mail :

    {{ $code }}

Ce code est valable pendant 5 minutes. Si vous n'avez pas demandé ce code, ignorez cet e-mail.

Cordialement,
L'équipe {{ config('neovision.plateforme') }}
