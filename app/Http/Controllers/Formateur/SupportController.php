<?php

namespace App\Http\Controllers\Formateur;

use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\Cours;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Page "Supports de cours" du formateur : liste + formulaire de dépôt.
// L'enregistrement du fichier lui-même est fait par CoursResourceController::store()
// (le MÊME code que l'admin : mêmes types, mêmes extensions, mêmes limites).
class SupportController extends Controller
{
    public function index(Request $request, Cours $cours)
    {
        // Mes classes de ce cours, la plus récente d'abord
        $mesClasses = Classe::where('formateur_id', Auth::id())
            ->where('cours_id', $cours->id)
            ->orderByDesc('date_debut');

        // Le formateur ne dépose des supports que pour un cours dont il anime au moins une classe
        abort_unless(
            (clone $mesClasses)->exists(),
            403,
            'Vous n\'animez aucune classe de ce cours.'
        );

        // Classe d'où l'on vient (pour les onglets) : celle demandée si c'est bien la sienne, sinon la plus récente
        $classe = $request->filled('classe')
            ? (clone $mesClasses)->whereKey($request->integer('classe'))->first()
            : null;
        $classe ??= $mesClasses->first();

        return view('cours.resources.formateur.index', [
            'cours' => $cours,
            'classe' => $classe,
            'resources' => $cours->resources()->orderByDesc('id')->get(),
        ]);
    }
}