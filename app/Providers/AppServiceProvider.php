<?php

namespace App\Providers;

use App\Http\Middleware\AbandonnerQuizVisiteur;
use App\Notifications\Messages\MailNeoVision;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Pagination\Paginator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */

    public function boot()
    {
        Schema::defaultStringLength(191);

        // Production : tous les liens générés (pages, e-mails) commencent par https://
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // $date->heureLocale() : la même date, convertie dans le fuseau horaire de la personne qui
        // consulte la page (les dates sont enregistrées en UTC). À utiliser pour TOUT affichage d'une
        // heure (created_at, fermee_le…). Les dates « jour seul » (date_debut, date_inscription…) n'en ont pas besoin.
        $heureLocale = function (?string $fuseau = null) {
            /** @var \Carbon\CarbonInterface $this */
            return $this->copy()->setTimezone($fuseau ?? \App\Support\Fuseau::courant());
        };
        \Carbon\Carbon::macro('heureLocale', $heureLocale);
        \Carbon\CarbonImmutable::macro('heureLocale', $heureLocale);

        // Pagination au format Bootstrap 5 (Velzon n'utilise pas Tailwind)
        Paginator::useBootstrapFive();

        Vite::useManifestFilename('.vite/manifest.json');

        // Ajoute mon middleware à la liste de priorité de Laravel, juste après StartSession.
        // Sans cela, Laravel peut le placer avant le démarrage de la session,
        // et la lecture de $request->session() échoue.
        app(Kernel::class)->addToMiddlewarePriorityAfter(
            StartSession::class,
            AbandonnerQuizVisiteur::class
        );

        // E-mail « Mot de passe oublié » / « Changer le mot de passe » (Password::sendResetLink) :
        // Laravel l'envoie en anglais avec son propre gabarit. On le remplace par un e-mail
        // en français, aux couleurs de NEO VISION (gabarit Emails.layout via MailNeoVision).
        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            // Même lien que celui de Laravel : route password.reset + token + e-mail
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            // Durée de validité du lien (config/auth.php, en minutes)
            $minutes = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

            return (new MailNeoVision)
                ->subject('Réinitialisation de votre mot de passe – ' . config('neovision.plateforme'))
                ->greeting('Bonjour ' . $notifiable->name . ',')
                ->line('Vous recevez cet e-mail car une demande de réinitialisation du mot de passe a été faite pour votre compte.')
                ->action('Réinitialiser mon mot de passe', $url)
                ->line('Ce lien expirera dans ' . $minutes . ' minutes.')
                ->line("Si vous n'êtes pas à l'origine de cette demande, aucune action n'est nécessaire : votre mot de passe reste inchangé.");
        });
    }
}