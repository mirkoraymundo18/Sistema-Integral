<div class="catalog-form !p-0">
    <span class="catalog-badge {{ $payment->estado === 'CONFIRMADO' ? 'catalog-good' : 'catalog-warning' }}">{{ $payment->estado_label }}</span>
    @if($payment->reviewed_at)
        <small>{{ $payment->reviewer?->name ?? 'Usuario no disponible' }} · {{ $payment->reviewed_at->copy()->timezone('America/Lima')->format('d/m/Y H:i') }}</small>
    @elseif($payment->estado === 'CONFIRMADO')
        <small>Contabilizado antes del proceso de verificación.</small>
    @endif
    @if($payment->motivo_rechazo)<small>Motivo: {{ $payment->motivo_rechazo }}</small>@endif
    @if($payment->sustento_tipo)
        <a class="catalog-link" href="{{ route('commercial.sales.payment.evidence',[$payment->lot_sale_id,$payment]) }}">Descargar sustento</a>
    @endif
    @if($payment->estado === 'PENDIENTE')
        @can('administrar-almacen')
            <details class="reservation-no-print"><summary class="catalog-link cursor-pointer">Verificar pago</summary>
                <form method="POST" action="{{ route('commercial.sales.payment.review',[$payment->lot_sale_id,$payment]) }}" class="catalog-form !px-0">
                    @csrf @method('PATCH')
                    <p class="catalog-help">{{ $payment->codigo }} · {{ $payment->medio }} · {{ $payment->referencia ?: 'Efectivo sin referencia' }}. Destino: {{ $payment->banco }} {{ $payment->cuenta_destino ?: 'Caja' }}. Compara el sustento con el movimiento de la cuenta o el ingreso a caja. Al confirmar, el importe se aplica a los pendientes más antiguos del saldo actual.</p>
                    <label>Decisión<select name="decision" required><option value="">Seleccionar</option><option value="CONFIRMADO">Confirmar ingreso recibido</option><option value="RECHAZADO">Rechazar pago</option></select></label>
                    <label>Motivo del rechazo<textarea name="motivo_rechazo" rows="2" maxlength="500" placeholder="Obligatorio si rechazas el pago"></textarea></label>
                    <label class="catalog-confirmation"><input type="checkbox" name="confirmacion" value="1" required><span>Revisé este pago y confirmo la decisión seleccionada.</span></label>
                    <button type="submit" class="catalog-button catalog-primary">Guardar decisión</button>
                </form>
            </details>
        @else
            <small>Administración debe verificar el ingreso.</small>
        @endcan
    @endif
</div>
