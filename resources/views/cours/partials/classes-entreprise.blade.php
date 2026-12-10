{{-- Message affiché à une ENTREPRISE à la place des classes d'un cours.
     Ses classes sont programmées sur mesure par l'administrateur (menu « Mes sessions »).
     Tous les moyens de contact (téléphone, WhatsApp, e-mail, carte) sont sur la page Contact :
     on n'en répète aucun ici. --}}
<div class="text-center py-5 px-3">
    <span class="avatar-lg d-inline-block mb-3">
        <span class="avatar-title rounded-circle bg-danger-subtle text-danger fs-1">
            <i class="ri-customer-service-2-line"></i>
        </span>
    </span>
    <h5 class="fw-bold mb-2">Classes sur mesure pour votre entreprise</h5>
    <p class="text-muted mb-0 mx-auto" style="max-width: 520px;">
        Les classes de ce cours sont programmées sur mesure pour votre entreprise.
        Contactez-nous pour en faire planifier une : elle apparaîtra ensuite dans
        <a href="{{ route('entreprise.sessions.index') }}">Mes sessions</a>.
    </p>

    <a href="{{ route('contact') }}" class="btn btn-danger mt-4">
        <i class="ri-mail-send-line align-middle me-1"></i>Nous contacter
    </a>
</div>