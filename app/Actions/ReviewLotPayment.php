<?php

namespace App\Actions;

use App\Models\LotPayment;
use App\Models\LotSale;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewLotPayment
{
    public function review(LotPayment $payment, string $decision, int $userId, ?string $reason = null): LotPayment
    {
        if (!in_array($decision, ['CONFIRMADO', 'RECHAZADO'], true)) {
            throw ValidationException::withMessages(['decision' => 'Selecciona confirmar o rechazar.']);
        }
        if ($decision === 'RECHAZADO' && trim($reason ?? '') === '') {
            throw ValidationException::withMessages(['motivo_rechazo' => 'Explica por qué se rechaza el pago.']);
        }

        return DB::transaction(function () use ($payment, $decision, $userId, $reason) {
            $sale = LotSale::lockForUpdate()->findOrFail($payment->lot_sale_id);
            $current = LotPayment::lockForUpdate()->findOrFail($payment->id);
            if ($current->estado === $decision) {
                return $current;
            }
            if ($current->estado !== 'PENDIENTE') {
                throw ValidationException::withMessages(['pago' => 'El pago ya fue revisado. Se conserva su decisión original.']);
            }
            if ($decision === 'CONFIRMADO') {
                $amount = Money::cents($current->monto);
                $paid = Money::cents($sale->total_pagado);
                $total = Money::cents($sale->precio_total);
                if ($amount <= 0 || $amount > $total - $paid) {
                    throw ValidationException::withMessages(['pago' => 'El importe supera el saldo actual. Revisa los pagos confirmados antes de continuar.']);
                }
                app(AllocateLotPayment::class)->allocate($sale, $current);
                $sale->total_pagado = Money::format($paid + $amount);
                $sale->estado = $paid + $amount === $total ? 'PAGADA' : 'PENDIENTE';
                $sale->save();
            }
            $current->estado = $decision;
            $current->reviewed_by = $userId;
            $current->reviewed_at = now();
            $current->motivo_rechazo = $decision === 'RECHAZADO' ? trim($reason) : null;
            if ($decision === 'RECHAZADO') {
                $current->clave_operacion = null;
            }
            $current->save();

            return $current;
        }, 3);
    }
}
