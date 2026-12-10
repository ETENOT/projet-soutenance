<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titre }} | NEO VISION</title>
    <link rel="stylesheet" href="{{ asset('build/css/bootstrap.min.css') }}">
</head>
<body class="bg-light">
    <div class="d-flex align-items-center justify-content-center min-vh-100 px-3">
        <div class="text-center" style="max-width: 460px">
            <img src="{{ asset('images/logo_neovision.png') }}" alt="NEO VISION" height="34" class="mb-4">
            <h1 class="h4 fw-bold">{{ $titre }}</h1>
            <p class="text-muted">{{ $message }}</p>
            <div class="d-flex justify-content-center gap-2">
                <a href="javascript:location.reload()" class="btn btn-primary">Réessayer</a>
                <a href="{{ url('/') }}" class="btn btn-outline-secondary">Accueil</a>
            </div>
        </div>
    </div>
</body>
</html>