<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactController extends Controller
{
    public function show()
    {
        return view('contact');
    }

    public function envoyer(Request $request)
    {
        // Champ piège « site » : invisible pour une personne, rempli par les robots
        if ($request->filled('site')) {
            return redirect()->route('contact');
        }

        $data = $request->validate([
            'nom'       => ['required', 'string', 'max:120'],
            'email'     => ['required', 'email', 'max:190'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'objet'     => ['nullable', 'string', 'max:150'],
            'message'   => ['required', 'string', 'max:3000'],
        ], [
            'nom.required'     => 'Indiquez votre nom.',
            'email.required'   => 'Indiquez votre adresse e-mail.',
            'email.email'      => "Cette adresse e-mail n'est pas valide.",
            'message.required' => 'Écrivez votre message.',
            'message.max'      => 'Votre message est trop long (3000 caractères maximum).',
        ]);

        $destinataire = config('neovision.email');

        if (! $destinataire) {
            return back()->withInput()
                ->with('error', "L'envoi n'est pas disponible pour le moment. Appelez-nous ou écrivez-nous directement.");
        }

        $texte = "Message reçu depuis la page Contact de la plateforme.\n\n"
            . "Nom : {$data['nom']}\n"
            . "E-mail : {$data['email']}\n"
            . 'Téléphone : ' . ($data['telephone'] ?? '—') . "\n\n"
            . $data['message'];

        try {
            Mail::raw($texte, function ($mail) use ($data, $destinataire) {
                $mail->to($destinataire)
                    ->replyTo($data['email'], $data['nom'])   // « Répondre » écrit directement à la personne
                    ->subject('[Contact plateforme] ' . ($data['objet'] ?: 'Nouveau message'));
            });
        } catch (Throwable $e) {
            report($e);   // l'erreur reste dans storage/logs, l'utilisateur voit un message simple

            return back()->withInput()
                ->with('error', "Votre message n'a pas pu être envoyé. Réessayez dans un instant ou appelez-nous.");
        }

        return redirect()->route('contact')
            ->with('success', 'Votre message a bien été envoyé. Nous vous répondons rapidement.');
    }
}