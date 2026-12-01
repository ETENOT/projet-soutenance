@php
    // Téléphone du profil (+24174123456) -> format local (074123456)
    $telephoneProfil = (string) auth()->user()?->particulier?->telephone;
    $numeroPropose = preg_match('/^\+241(7[467]|6[0256])\d{6}$/', $telephoneProfil) ? '0' . substr($telephoneProfil, 4) : '';
@endphp

<div class="mb-3">
    <label for="numero_mobile" class="form-label">Numéro Mobile Money <span class="text-danger">*</span></label>
    <div class="input-group">
        <span class="input-group-text"><i class="ri-smartphone-line"></i></span>
        <input type="tel" name="numero_mobile" id="numero_mobile" inputmode="numeric" autocomplete="tel-national"
               class="form-control @error('numero_mobile') is-invalid @enderror"
               value="{{ old('numero_mobile', $numeroPropose) }}" placeholder="074 12 34 56" required>
    </div>
    @error('numero_mobile')
        <div class="text-danger fs-13 mt-1">{{ $message }}</div>
    @enderror
    <div class="form-text">Airtel Money (074, 076, 077) ou Moov Money (060, 062, 065, 066) : validez la demande avec votre code PIN.</div>
</div>