{{-- Envoi refusé par le serveur (fichier plus gros que post_max_size) : voir App\Exceptions\Handler --}}
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fichier trop volumineux | NEO VISION</title>
    <link href="{{ URL::asset('build/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ URL::asset('build/css/icons.min.css') }}" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh">
    <div class="card shadow-sm border-0" style="max-width: 480px">
        <div class="card-body text-center p-4">
            <i class="ri-error-warning-line text-danger" style="font-size: 48px"></i>
            <h4 class="mt-2">Fichier trop volumineux</h4>
            <p class="text-muted mb-4">{{ $message }}</p>
            {{-- Revient au formulaire (sans le renvoyer) pour choisir un fichier plus léger --}}
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn btn-primary"
               onclick="if (history.length > 1) { history.back(); return false; }">
                <i class="ri-arrow-left-line me-1"></i>Retour
            </a>
        </div>
    </div>
</body>
</html>
