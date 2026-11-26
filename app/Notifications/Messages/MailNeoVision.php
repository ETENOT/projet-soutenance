<?php

// app/Notifications/Messages/MailNeoVision.php

namespace App\Notifications\Messages;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * MailMessage aux couleurs de NEO VISION.
 *
 * S'utilise EXACTEMENT comme un MailMessage classique (subject, greeting, line, action...),
 * mais le rendu passe par nos propres vues au lieu du gabarit anglais de Laravel :
 *   - resources/views/Emails/notification.blade.php        (version HTML, gabarit Emails.layout)
 *   - resources/views/Emails/notification-texte.blade.php  (version texte brut)
 *
 * Exemple :
 *   return (new MailNeoVision)
 *       ->subject('Inscription enregistrée – Formation NéoVision')
 *       ->greeting('Bonjour ' . $notifiable->name . ',')
 *       ->line('Votre inscription est enregistrée.')
 *       ->details(['Cours' => 'Excel', 'Horaires' => '08h00 – 12h00'])
 *       ->action('Voir mes classes', route('cours.mes'));
 */
class MailNeoVision extends MailMessage
{
    /**
     * Vues utilisées par défaut : [HTML, texte]. Un appel à ->view(...) les remplace
     * (c'est ce que font BienvenuePlateforme et VerifyEmailWithCode, qui ont leur propre vue).
     *
     * @var array
     */
    public $view = ['Emails.notification', 'Emails.notification-texte'];

    // Pas de salutation anglaise « Regards, Laravel » : la vue affiche « Cordialement, L'équipe ... »
    public $salutation = null;

    /**
     * Ajoute un encadré récapitulatif (« libellé => valeur ») affiché avant le bouton.
     * Les valeurs vides sont ignorées par la vue.
     */
    public function details(array $details): static
    {
        $this->viewData['details'] = array_merge($this->viewData['details'] ?? [], $details);

        return $this;
    }
}
