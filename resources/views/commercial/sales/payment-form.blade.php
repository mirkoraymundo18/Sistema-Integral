<section id="payment-section" class="pay-panel reservation-no-print" data-payment-panel aria-labelledby="collect-tab" tabindex="0">
    <div class="pay-section-heading"><div><h2>Registrar un pago</h2><p>Registro → verificación por Administración → actualización de deuda y constancia.</p></div><span class="pay-safe-label">{{ $sale->moneda }} · {{ $sale->codigo }}</span></div>
    <form method="POST" enctype="multipart/form-data" action="{{ route('commercial.sales.payment',$sale) }}" data-sale-payment data-sale-id="{{ $sale->id }}" data-balance-cents="{{ \App\Support\Money::cents($sale->saldo) }}" data-currency="{{ $sale->moneda }}" class="pay-form-layout">
        @csrf
        <input type="hidden" name="token" value="{{ old('token',$token) }}">
        <input type="hidden" name="saldo_esperado" value="{{ $sale->saldo }}">
        <script type="application/json" data-payment-schedule>@json($paymentSchedule)</script>

        <div class="pay-fields-card catalog-form">
            <fieldset class="pay-fieldset"><legend><span>1</span> Elige qué vas a pagar</legend><p class="pay-fieldset-help">El importe se calcula con los pendientes de esta compra.</p>
                <div class="catalog-fields">
                    <label>Tipo de pago<select name="modo_pago" required>
                        @if($paymentSchedule->isNotEmpty())
                            <option value="SIGUIENTE" @selected(old('modo_pago',$defaultPaymentMode) === 'SIGUIENTE')>Pagar {{ $paymentSchedule->first()['concepto'] }} pendiente</option>
                        @endif
                        @if($sale->modalidad === 'CUOTAS' && $paymentSchedule->where('numero','>',0)->count())
                            <option value="ADELANTO" @selected(old('modo_pago',$defaultPaymentMode) === 'ADELANTO')>Adelantar varias cuotas</option>
                        @endif
                        <option value="SALDO" @selected(old('modo_pago',$defaultPaymentMode) === 'SALDO')>Cancelar toda la deuda</option>
                        <option value="LIBRE" @selected(old('modo_pago',$defaultPaymentMode) === 'LIBRE')>Otro importe / abono parcial</option>
                    </select></label>
                    @if($sale->modalidad === 'CUOTAS' && $paymentSchedule->where('numero','>',0)->count())
                        <label data-payment-count>Cuotas a cubrir<select name="cantidad_cuotas">
                            @foreach(range(1,$paymentSchedule->where('numero','>',0)->count()) as $count)
                                <option value="{{ $count }}" @selected((int)old('cantidad_cuotas',1) === $count)>{{ $count }} {{ $count === 1 ? 'cuota' : 'cuotas' }}</option>
                            @endforeach
                        </select><small>La inicial pendiente se cubre primero.</small></label>
                    @endif
                </div>
            </fieldset>

            <fieldset class="pay-fieldset"><legend><span>2</span> Importe y fecha</legend>
                <div class="catalog-fields"><label>Importe recibido ({{ $sale->moneda }})<input class="pay-amount-input" name="monto" type="number" step="0.01" min="0.01" max="{{ $sale->saldo }}" required value="{{ old('monto',$suggestedAmount) }}" placeholder="0.00"><small data-payment-amount-help>Importe sugerido según el saldo pendiente.</small></label><label>Fecha del pago<input type="date" name="fecha_pago" required min="{{ $sale->created_at->copy()->timezone('America/Lima')->toDateString() }}" max="{{ now('America/Lima')->toDateString() }}" value="{{ old('fecha_pago',now('America/Lima')->toDateString()) }}"><small>Fecha actual de Perú; ajustable para pagos anteriores.</small></label></div>
            </fieldset>

            <fieldset class="pay-fieldset pay-channel-section" data-payment-channel>
                <legend><span>3</span> ¿Cómo se recibió el dinero?</legend>
                <p class="pay-fieldset-help">Elige el medio y completa los datos del ingreso. El voucher es opcional.</p>
                <div class="pay-method-grid" role="radiogroup" aria-label="Medio de pago">
                    @foreach(['EFECTIVO'=>['Efectivo','Ingreso a caja','cash'],'TRANSFERENCIA'=>['Transferencia','Entre cuentas','kardex'],'DEPOSITO'=>['Depósito','Banco o agente','building'],'YAPE'=>['Yape','Billetera digital','Y'],'PLIN'=>['Plin','Billetera digital','P']] as $key=>$option)
                        <label class="pay-method-option">
                            <input class="pay-method-radio" type="radio" name="metodo" value="{{ $key }}" required @checked(old('metodo','EFECTIVO') === $key) data-method-label="{{ $option[0] }}">
                            <span class="pay-method-card">
                                <span class="pay-method-mark @if($key === 'YAPE') pay-method-yape @elseif($key === 'PLIN') pay-method-plin @endif">@if(in_array($key,['YAPE','PLIN'],true)){{ $option[2] }}@else<x-erp-icon :name="$option[2]" />@endif</span>
                                <span class="pay-method-copy"><strong>{{ $option[0] }}</strong><small>{{ $option[1] }}</small></span>
                                <span class="pay-method-check"><x-erp-icon name="check" /></span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('metodo')<p class="pay-field-error">{{ $message }}</p>@enderror
                <div class="pay-channel-note"><x-erp-icon name="counts" /><p data-payment-channel-note>Registra el ingreso recibido en caja. El sustento es opcional para efectivo.</p></div>

                <div class="pay-digital-fields" data-payment-digital-fields>
                    <div class="pay-subheading"><strong>Datos del ingreso</strong><span>Según tu comprobante</span></div>
                    <div class="catalog-fields">
                        <label data-payment-bank-field>Banco receptor<input name="banco" list="payment-banks-{{ $sale->id }}" maxlength="100" value="{{ old('banco') }}" placeholder="Selecciona o escribe el banco" autocomplete="off">@error('banco')<small class="pay-field-error">{{ $message }}</small>@enderror</label>
                        <label data-payment-account-field><span data-payment-account-label>Cuenta que recibió el pago</span><input name="cuenta_destino" maxlength="100" value="{{ old('cuenta_destino') }}" placeholder="Número de cuenta o CCI" autocomplete="off"><small data-payment-account-help>Ingresa la cuenta receptora de la empresa.</small>@error('cuenta_destino')<small class="pay-field-error">{{ $message }}</small>@enderror</label>
                    </div>
                    <datalist id="payment-banks-{{ $sale->id }}"><option value="BCP"><option value="Interbank"><option value="BBVA"><option value="Scotiabank"><option value="Banco de la Nación"></datalist>
                    <label class="pay-reference-field">Número de operación<input name="referencia" maxlength="100" value="{{ old('referencia') }}" placeholder="Ej. 001234567" autocomplete="off"><small>Cópialo tal como aparece en el comprobante.</small>@error('referencia')<small class="pay-field-error">{{ $message }}</small>@enderror</label>
                </div>

                <div class="pay-evidence" data-payment-evidence>
                    <div class="pay-subheading"><strong>Voucher o sustento</strong><span class="pay-evidence-tag" data-evidence-requirement>Opcional</span></div>
                    <div class="pay-evidence-picker">
                        <input id="payment-voucher-{{ $sale->id }}" class="pay-voucher-input" name="sustento" type="file" accept="image/jpeg,image/png,application/pdf" aria-describedby="payment-voucher-help-{{ $sale->id }} payment-voucher-error-{{ $sale->id }}" data-evidence-input>
                        <label for="payment-voucher-{{ $sale->id }}" class="pay-dropzone" data-evidence-dropzone>
                            <span class="pay-upload-symbol"><x-erp-icon name="upload" /></span>
                            <strong>Arrastra tu voucher aquí</strong>
                            <span>o elige una imagen o un PDF de tu dispositivo</span>
                            <span class="pay-file-button">Elegir archivo <span aria-hidden="true">↗</span></span>
                        </label>
                        <div class="pay-evidence-preview" data-evidence-preview hidden>
                            <div class="pay-evidence-thumbnail"><img data-evidence-image alt="Vista previa del voucher seleccionado" hidden><span data-evidence-pdf><x-erp-icon name="file" /><strong>PDF</strong></span></div>
                            <div class="pay-evidence-details"><span class="pay-evidence-ready"><x-erp-icon name="check" /> Listo para adjuntar</span><strong data-evidence-name></strong><small data-evidence-size></small><div class="pay-evidence-actions"><a class="pay-evidence-open" data-evidence-open target="_blank" rel="noopener">Abrir archivo ↗</a><button type="button" data-evidence-replace>Cambiar</button><button type="button" data-evidence-remove>Quitar</button></div></div>
                        </div>
                    </div>
                    <p id="payment-voucher-help-{{ $sale->id }}" class="pay-evidence-help">JPG, PNG o PDF · máximo 2 MB. Comprueba que el importe y la operación sean legibles.</p>
                    <p id="payment-voucher-error-{{ $sale->id }}" class="pay-field-error" role="alert" data-evidence-error>@error('sustento'){{ $message }}@enderror</p>
                    <span class="sr-only" role="status" aria-live="polite" data-evidence-status></span>
                    <dialog class="pay-evidence-dialog" data-evidence-viewer aria-labelledby="voucher-viewer-title-{{ $sale->id }}"><div class="pay-evidence-dialog-heading"><div><h3 id="voucher-viewer-title-{{ $sale->id }}">Vista previa del voucher</h3><p data-evidence-viewer-name></p></div><button type="button" data-evidence-viewer-close aria-label="Cerrar vista previa"><x-erp-icon name="close" /></button></div><div class="pay-evidence-viewer-image"><img data-evidence-viewer-image alt="Voucher seleccionado ampliado"></div></dialog>
                    @if($errors->any())<p class="pay-evidence-help">Por seguridad, vuelve a adjuntar el archivo después de corregir los datos.</p>@endif
                </div>

                <details class="pay-observation" @if(old('observaciones')) open @endif><summary>Añadir una observación <span>Opcional</span></summary><label><span class="sr-only">Observación del pago</span><textarea name="observaciones" maxlength="500" rows="3" placeholder="Escribe una aclaración para Administración">{{ old('observaciones') }}</textarea></label></details>
            </fieldset>
        </div>

        <aside class="pay-review-card" aria-label="Resumen del pago a registrar">
            <p class="catalog-eyebrow">Resumen del pago</p><h3>Importe a registrar</h3><strong class="pay-review-amount" data-payment-total>{{ $sale->moneda }} {{ number_format((float)$suggestedAmount,2) }}</strong>
            <p class="pay-review-description" role="status" data-payment-summary>Se cubren primero los pendientes más antiguos.</p>
            <div class="pay-review-balance" data-payment-balance></div>
            <dl class="pay-registration-summary"><div><dt>Medio de pago</dt><dd data-payment-method-summary>Efectivo</dd></div><div><dt>Sustento</dt><dd data-payment-evidence-summary>Sin archivo · puedes continuar</dd></div></dl>
            <details class="pay-allocation-details"><summary>Ver distribución por cuotas</summary><p class="catalog-help sm:hidden">Desliza para ver los importes.</p><div class="catalog-table-wrap payment-preview-table"><table class="catalog-table"><thead><tr><th>Concepto</th><th>Vence</th><th>Aplicar</th><th>Saldo</th></tr></thead><tbody data-payment-rows></tbody></table></div></details>
            <button class="catalog-button catalog-primary pay-submit" type="submit" data-payment-submit>Revisar y registrar pago</button>
            <p class="pay-review-note">El registro queda pendiente. Administración debe comprobar el ingreso antes de que cambie la deuda. La distribución mostrada es una proyección.</p>
        </aside>
    </form>

    <dialog class="reservation-dialog pay-confirm-dialog" data-payment-review aria-labelledby="payment-review-title"><div class="catalog-form"><p class="catalog-eyebrow">Última revisión</p><h2 id="payment-review-title" tabindex="-1">Enviar pago a verificación</h2><p class="pay-confirm-client">{{ $sale->ficha_cliente['nombre'] }} · {{ $sale->codigo }}</p><p class="pay-confirm-amount" data-payment-review-summary></p><p class="catalog-help" data-payment-review-date></p><p class="pay-confirm-evidence" data-payment-review-destination></p><p class="pay-confirm-evidence" data-payment-review-evidence></p><ul class="payment-review-list" data-payment-review-rows></ul><p class="pay-review-balance" data-payment-review-balance></p><div class="catalog-actions"><button class="catalog-button" type="button" data-payment-edit>Seguir revisando</button><button class="catalog-button catalog-primary" type="button" data-payment-confirm>Enviar pago a verificación</button></div></div></dialog>
</section>
