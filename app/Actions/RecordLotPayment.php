<?php
namespace App\Actions;
use App\Models\LotPayment;
use App\Models\LotSale;
use App\Support\Money;
use App\Support\PaymentProposal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RecordLotPayment {
    public function record(LotSale $sale, array $data, int $userId): LotPayment {
        return DB::transaction(function () use ($sale, $data, $userId) {
            $current = LotSale::lockForUpdate()->findOrFail($sale->id);
            $previous = LotPayment::where('token', $data['token'])->first();
            if ($previous) {
                if ((int) $previous->lot_sale_id !== (int) $current->id) {
                    throw ValidationException::withMessages(['pago' => 'Vuelve a abrir la ficha para registrar otro pago.']);
                }
                return $previous;
            }
            $amount = Money::cents($data['monto']);
            $paid = Money::cents($current->total_pagado);
            $total = Money::cents($current->precio_total);
            if (isset($data['saldo_esperado']) && Money::cents($data['saldo_esperado']) !== $total - $paid) {
                throw ValidationException::withMessages(['pago' => 'El saldo cambió mientras revisabas el pago. Recarga la venta antes de confirmar.']);
            }
            $mode = $data['modo_pago'] ?? 'LIBRE';
            if (!in_array($mode, ['LIBRE','SIGUIENTE','ADELANTO','SALDO'], true)) {
                throw ValidationException::withMessages(['modo_pago' => 'Selecciona una operación válida.']);
            }
            if ($mode !== 'LIBRE') {
                $rows = $current->installments()->whereColumn('pagado','<','monto')->orderBy('numero')->lockForUpdate()->get()
                    ->map(fn ($row) => ['numero' => $row->numero, 'saldo_centimos' => Money::cents($row->saldo)])->all();
                if ($mode === 'ADELANTO' && $current->modalidad !== 'CUOTAS') {
                    throw ValidationException::withMessages(['modo_pago' => 'Los adelantos por cuotas requieren una venta con cronograma mensual.']);
                }
                try {
                    $expected = PaymentProposal::amount($mode, $rows, $total - $paid, (int) ($data['cantidad_cuotas'] ?? 1));
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['cantidad_cuotas' => $e->getMessage()]);
                }
                if (!isset($data['saldo_esperado']) || Money::cents($data['saldo_esperado']) !== $total - $paid || $amount !== $expected) {
                    throw ValidationException::withMessages(['pago' => 'El saldo o las cuotas cambiaron. Recarga la venta y revisa el importe antes de confirmar.']);
                }
            }
            if ($amount <= 0 || $amount > $total - $paid) {
                throw ValidationException::withMessages(['monto' => 'El pago debe ser positivo y no superar el saldo pendiente.']);
            }
            $data['referencia'] = isset($data['referencia']) ? mb_strtoupper(trim($data['referencia'])) : null;
            $data['banco'] = isset($data['banco']) ? mb_strtoupper(trim($data['banco'])) : null;
            $data['cuenta_destino'] = isset($data['cuenta_destino']) ? preg_replace('/\s+/u', '', mb_strtoupper($data['cuenta_destino'])) : null;
            if (!empty($data['referencia']) && $current->payments()->where('estado', '!=', 'RECHAZADO')->where('metodo', $data['metodo'])->where('referencia', $data['referencia'])->exists()) {
                throw ValidationException::withMessages(['referencia' => 'Esta referencia ya está registrada para la venta y el método elegidos.']);
            }
            unset($data['saldo_esperado']);
            $data['modo_pago'] = $mode;
            $data['cantidad_cuotas'] = $mode === 'ADELANTO' ? (int) ($data['cantidad_cuotas'] ?? 1) : null;
            $data['estado'] = 'PENDIENTE';
            $data['clave_operacion'] = $data['metodo'] === 'EFECTIVO' ? null : hash('sha256', implode('|', [
                in_array($data['metodo'], ['TRANSFERENCIA', 'DEPOSITO'], true) ? 'BANCO' : $data['metodo'],
                $data['banco'] ?? '', $data['cuenta_destino'] ?? '', $data['fecha_pago'], $data['referencia'] ?? '',
            ]));
            if ($data['clave_operacion'] && LotPayment::where('clave_operacion', $data['clave_operacion'])->exists()) {
                throw ValidationException::withMessages(['referencia' => 'Esta operación ya está registrada, incluso si corresponde a otra compra.']);
            }
            try {
                return $current->payments()->create([...$data, 'created_by' => $userId]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
                throw ValidationException::withMessages(['referencia' => 'El pago o la operación ya fue registrado. Recarga el historial.']);
            }
        }, 3);
    }
}
