<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LotPayment extends Model {
    protected $guarded = ['id'];
    public const METHODS = ['EFECTIVO' => 'Efectivo', 'TRANSFERENCIA' => 'Transferencia bancaria', 'DEPOSITO' => 'Depósito bancario', 'YAPE' => 'Yape', 'PLIN' => 'Plin'];
    public const HISTORY_COLUMNS = ['lot_payments.id', 'lot_payments.lot_sale_id', 'lot_payments.monto', 'lot_payments.fecha_pago', 'lot_payments.metodo', 'lot_payments.referencia', 'lot_payments.observaciones', 'lot_payments.created_by', 'lot_payments.created_at', 'lot_payments.modo_pago', 'lot_payments.cantidad_cuotas', 'lot_payments.estado', 'lot_payments.banco', 'lot_payments.cuenta_destino', 'lot_payments.sustento_tipo', 'lot_payments.reviewed_by', 'lot_payments.reviewed_at', 'lot_payments.motivo_rechazo'];
    protected $casts = ['monto' => 'decimal:2', 'fecha_pago' => 'date', 'reviewed_at' => 'datetime'];
    protected $hidden = ['sustento_contenido'];
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by')->withTrashed(); }
    public function getMedioAttribute(): string { return self::METHODS[$this->metodo] ?? $this->metodo; }
    public function getEstadoLabelAttribute(): string {
        return match ($this->estado) {
            'PENDIENTE' => 'Pendiente de verificación',
            'RECHAZADO' => 'Rechazado',
            default => $this->reviewed_at ? 'Confirmado' : 'Registro anterior',
        };
    }
    public function sale() { return $this->belongsTo(LotSale::class, 'lot_sale_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by')->withTrashed(); }
    public function getCodigoAttribute(): string { return 'PAG-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT); }
    public function allocations() { return $this->hasMany(PaymentAllocation::class); }
    public function getConceptoAttribute(): string {
        return match ($this->modo_pago) {
            'SIGUIENTE' => 'Pago del siguiente vencimiento',
            'ADELANTO' => 'Pago o adelanto de '.$this->cantidad_cuotas.' cuotas',
            'SALDO' => 'Cancelación del saldo total',
            default => 'Abono libre',
        };
    }
}
