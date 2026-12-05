<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-topbar="light" data-sidebar-image="none">

    <head>
    <meta charset="utf-8" />
    <title>@yield('title') | NEO VISION</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta content="Premium Multipurpose Admin & Dashboard Template" name="description" />
    <meta content="NEO VISION" name="author" />
    <!-- App favicon -->
    <link rel="icon" type="image/x-icon" href="{{ URL::asset('images/favicon.ico') }}">
    <link rel="icon" type="image/png" href="{{ URL::asset('images/favicon.png') }}">
        @include('layouts.head-css')
  </head>

    @yield('body')

    @yield('content')

    @include('layouts.vendor-scripts')
    {{-- Contrôle des fichiers choisis (extension, taille) avant l'envoi : pop-up d'erreur --}}
    @include('layouts.controle-fichiers')
    </body>
</html>
