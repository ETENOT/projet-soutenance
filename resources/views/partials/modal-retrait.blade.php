{{--
    Fenêtre de confirmation partagée pour SUPPRIMER une promotion ou une remise.

    Tout bouton qui porte data-retrait-action ouvre cette fenêtre :
      data-retrait-action   : URL de la route DELETE à appeler (obligatoire)
      data-retrait-titre    : titre de la fenêtre (ex. « Supprimer la promotion »)
      data-retrait-message  : phrase de confirmation affichée à l'admin

    Le formulaire est envoyé en DELETE (via @method) avec le jeton CSRF.
    Le script écoute l'événement « show.bs.modal », émis quand Bootstrap ouvre la fenêtre.
--}}
<div class="modal fade" id="modalRetrait" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="formRetrait" method="POST" action="#">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h5 class="modal-title" id="retraitTitre">Supprimer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0" id="retraitMessage"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="ri-delete-bin-line me-1"></i>Supprimer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // Recopie l'URL, le titre et le message du bouton cliqué dans la fenêtre de confirmation
    document.getElementById('modalRetrait').addEventListener('show.bs.modal', function (e) {
        const d = e.relatedTarget ? e.relatedTarget.dataset : {};
        document.getElementById('formRetrait').action = d.retraitAction || '#';
        document.getElementById('retraitTitre').textContent = d.retraitTitre || 'Supprimer';
        document.getElementById('retraitMessage').textContent = d.retraitMessage || 'Confirmer la suppression ?';
    });
</script>
