<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cartera extends Model
{
    use SoftDeletes;

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_PAGADO = 'pagado';

    public const ESTADO_ACUERDO_PAGO = 'acuerdo_pago';

    public const ESTADO_VENCIDO = 'vencido';

    public const TOLERANCIA_SALDO = 0.01;

    protected $fillable = [
        'poliza_id', 'valor_a_pagar', 'fecha_limite', 'estado',
    ];

    protected $appends = ['total_abonado', 'saldo_pendiente', 'dias_en_cartera'];

    protected $casts = [
        'fecha_limite' => 'date',
        'valor_a_pagar' => 'decimal:2',
    ];

    public function poliza()
    {
        return $this->belongsTo(Poliza::class);
    }

    public function abonos()
    {
        return $this->hasMany(AbonoCartera::class);
    }

    public function getTotalAbonadoAttribute(): float
    {
        return (float) $this->abonos()->sum('monto');
    }

    public function getSaldoPendienteAttribute(): float
    {
        return max(0.0, (float) $this->valor_a_pagar - $this->total_abonado);
    }

    public function getDiasEnCarteraAttribute(): int
    {
        $fechaReferencia = $this->poliza?->expedicion_fecha ?? $this->created_at ?? now();

        if ($this->estado === self::ESTADO_PAGADO) {
            $ultimoAbono = $this->abonos()->latest('fecha_pago')->first();
            $fechaFin = $ultimoAbono ? $ultimoAbono->fecha_pago : now();
        } else {
            $fechaFin = now();
        }

        return (int) $fechaReferencia->diffInDays($fechaFin);
    }

    /**
     * Recalcula y persiste el estado financiero de la cartera con base en sus abonos vigentes.
     */
    public function recalcularEstado(): void
    {
        $totalAbonado = (float) $this->abonos()->sum('monto');
        $saldoPendiente = max(0.0, (float) $this->valor_a_pagar - $totalAbonado);

        if ($saldoPendiente <= 0.0) {
            $nuevoEstado = self::ESTADO_PAGADO;
        } elseif ($totalAbonado > 0.0) {
            $nuevoEstado = self::ESTADO_ACUERDO_PAGO;
        } else {
            $nuevoEstado = self::ESTADO_PENDIENTE;
        }

        if ($this->estado !== $nuevoEstado) {
            $this->update(['estado' => $nuevoEstado]);
        }
    }
}
