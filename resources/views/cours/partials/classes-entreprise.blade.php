{{-- Message affiché à une ENTREPRISE à la place des classes d'un cours.
     Ses classes sont programmées sur mesure par l'administrateur (menu « Mes sessions »). --}}
<div class="text-center py-5 px-3">
    <span class="avatar-lg d-inline-block mb-3">
        <span class="avatar-title rounded-circle bg-danger-subtle text-danger fs-1">
            <i class="ri-customer-service-2-line"></i>
        </span>
    </span>
    <h5 class="fw-bold mb-2">Classes sur mesure pour votre entreprise</h5>
    <p class="text-muted mb-0 mx-auto" style="max-width: 520px;">
        Pour inscrire des membres de votre entreprise à une classe de ce cours, contactez le
        <strong>service client de NéoVision</strong> afin de faire programmer des classes.
        Elles apparaîtront ensuite dans <a href="{{ route('entreprise.sessions.index') }}">Mes sessions</a>.
    </p>

    {{-- Moyens de contact (valeurs saisies dans .env : NEOVISION_TELEPHONE / WHATSAPP / EMAIL) --}}
    @php
        $nvTel = config('neovision.telephone');
        $nvWhatsapp = preg_replace('/\D+/', '', config('neovision.whatsapp') ?: ($nvTel ?? ''));
        $nvEmail = config('neovision.email');
    @endphp
    @if ($nvTel || $nvWhatsapp || $nvEmail)
        <div class="d-flex flex-wrap justify-content-center gap-2 mt-4">
            @if ($nvTel)
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $nvTel) }}" class="btn btn-danger">
                    <i class="ri-phone-line align-middle me-1"></i>{{ $nvTel }}
                </a>
            @endif
            @if ($nvWhatsapp)
                <a href="https://wa.me/{{ $nvWhatsapp }}" target="_blank" rel="noopener" class="btn btn-success">
                    <i class="ri-whatsapp-line align-middle me-1"></i>WhatsApp
                </a>
            @endif
            @if ($nvEmail)
                <a href="mailto:{{ $nvEmail }}?subject={{ rawurlencode('Classes pour mon entreprise : ' . ($cours->titre ?? '')) }}" class="btn btn-outline-danger">
                    <i class="ri-mail-line align-middle me-1"></i>{{ $nvEmail }}
                </a>
            @endif
        </div>
    @endif
</div>