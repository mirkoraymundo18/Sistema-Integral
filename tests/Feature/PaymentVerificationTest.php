<?php

namespace Tests\Feature;

use App\Actions\ConfirmLotSale;
use App\Actions\CreateLotReservation;
use App\Actions\RecordLotPayment;
use App\Actions\ReviewLotPayment;
use App\Models\Client;
use App\Models\LotPayment;
use App\Models\LotSale;
use App\Models\RealEstateProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function purchase(User $admin, string $dni = '71826349'): LotSale
    {
        $client = Client::forceCreate(['dni' => $dni, 'nombres' => 'Cliente', 'apellidos' => 'Prueba', 'created_by' => $admin->id]);
        $project = RealEstateProject::create(['nombre' => 'Proyecto '.$dni, 'ubicacion' => 'Huancayo']);
        $lot = $project->lots()->forceCreate(['updated_by' => $admin->id, 'manzana' => 'A', 'numero' => '01', 'area_m2' => 100, 'precio_total' => '1000.00', 'moneda' => 'PEN', 'estado' => 'DISPONIBLE']);
        $reservation = app(CreateLotReservation::class)->create(['token' => (string) Str::uuid(), 'client_id' => $client->id, 'land_lot_id' => $lot->id, 'fecha_vencimiento' => now('America/Lima')->addDays(7)->toDateString(), 'precio_acordado' => '1000.00'], $admin->id);
        return app(ConfirmLotSale::class)->confirm($reservation, $admin->id, null);
    }

    private function data(array $extra = []): array
    {
        return [...['token' => (string) Str::uuid(), 'monto' => '100.00', 'fecha_pago' => now('America/Lima')->toDateString(), 'metodo' => 'EFECTIVO'], ...$extra];
    }

    public function test_pending_payment_is_not_money_received_and_only_admin_can_confirm_once(): void
    {
        $admin = User::factory()->create(['role' => 'ADMINISTRADOR']);
        $operator = User::factory()->create(['role' => 'OPERADOR']);
        $sale = $this->purchase($admin);
        $data = $this->data();
        $this->withoutVite()->actingAs($operator);
        $this->post(route('commercial.sales.payment', $sale), $data)->assertSessionHasNoErrors();
        $this->post(route('commercial.sales.payment', $sale), $data)->assertSessionHasNoErrors();
        $payment = LotPayment::sole();
        $this->assertSame('PENDIENTE', $payment->estado);
        $this->assertSame('0.00', $sale->refresh()->total_pagado);
        $this->assertDatabaseCount('payment_allocations', 0);
        $this->get(route('commercial.sales.receipt', [$sale, $payment]))->assertNotFound();
        $this->get(route('commercial.payments.index'))->assertOk()->assertSee('Pendiente de verificación')->assertViewHas('totals', fn ($rows) => $rows->isEmpty());
        $this->get(route('dashboard'))->assertOk()->assertViewHas('business', fn ($business) => $business['cashTotals'] === []);
        $review = ['decision' => 'CONFIRMADO', 'confirmacion' => 1];
        $this->patch(route('commercial.sales.payment.review', [$sale, $payment]), $review)->assertForbidden();
        $this->actingAs($admin)->patch(route('commercial.sales.payment.review', [$sale, $payment]), $review)->assertSessionHasNoErrors();
        $this->patch(route('commercial.sales.payment.review', [$sale, $payment]), $review)->assertSessionHasNoErrors();
        $this->assertSame('100.00', $sale->refresh()->total_pagado);
        $this->assertSame('900.00', $sale->saldo);
        $this->assertSame($admin->id, $payment->refresh()->reviewed_by);
        $this->assertNotNull($payment->reviewed_at);
        $this->assertDatabaseCount('payment_allocations', 1);
        $this->get(route('commercial.sales.receipt', [$sale, $payment]))->assertOk()->assertSee('Verificado por');
        $this->get(route('commercial.clients.show', $sale->client_id))->assertOk()->assertSee('Confirmado');
        $this->patch(route('commercial.sales.payment.review', [$sale, $payment]), ['decision' => 'RECHAZADO', 'confirmacion' => 1, 'motivo_rechazo' => 'Intento de cambiar decisión'])->assertSessionHasErrors('pago');
    }

    public function test_rejection_requires_reason_preserves_balance_and_has_no_receipt(): void
    {
        $admin = User::factory()->create(['role' => 'ADMINISTRADOR']);
        $sale = $this->purchase($admin);
        $payment = app(RecordLotPayment::class)->record($sale, $this->data(), $admin->id);
        $this->withoutVite()->actingAs($admin);
        $url = route('commercial.sales.payment.review', [$sale, $payment]);
        $this->patch($url, ['decision' => 'RECHAZADO', 'confirmacion' => 1])->assertSessionHasErrors('motivo_rechazo');
        $this->patch($url, ['decision' => 'RECHAZADO', 'confirmacion' => 1, 'motivo_rechazo' => 'No ingresó a caja'])->assertSessionHasNoErrors();
        $this->assertSame('RECHAZADO', $payment->refresh()->estado);
        $this->assertSame('1000.00', $sale->refresh()->saldo);
        $this->get(route('commercial.sales.show', $sale))->assertOk()->assertSee('No ingresó a caja');
        $this->get(route('commercial.sales.receipt', [$sale, $payment]))->assertNotFound();
    }

    public function test_digital_evidence_is_private_and_survives_without_local_disk(): void
    {
        $admin = User::factory()->create(['role' => 'ADMINISTRADOR']);
        $sale = $this->purchase($admin);
        $this->withoutVite()->actingAs($admin);
        $data = $this->data(['metodo' => 'YAPE', 'referencia' => 'YAPE-01', 'cuenta_destino' => '999888777']);
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";
        $data['sustento'] = UploadedFile::fake()->createWithContent('voucher.pdf', $content);
        $this->post(route('commercial.sales.payment', $sale), $data)->assertSessionHasNoErrors();
        $payment = LotPayment::sole();
        $this->assertSame($content, base64_decode($payment->sustento_contenido));
        $url = route('commercial.sales.payment.evidence', [$sale, $payment]);
        $this->get($url)->assertOk()->assertContent($content)->assertHeader('X-Content-Type-Options', 'nosniff');
        $other = $this->purchase($admin, '72648391');
        $this->get(route('commercial.sales.payment.evidence', [$other, $payment]))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'OBRERO']))->get($url)->assertForbidden();
        $this->actingAs($admin)->get(route('commercial.payments.index', ['metodo' => 'YAPE', 'estado' => 'PENDIENTE']))->assertOk()->assertViewHas('payments', fn ($rows) => $rows->total() === 1);
    }

    public function test_every_payment_method_can_be_registered_and_confirmed_without_a_voucher(): void
    {
        $admin = User::factory()->create(['role' => 'ADMINISTRADOR']);
        $sale = $this->purchase($admin);
        $this->withoutVite()->actingAs($admin);
        foreach (array_keys(LotPayment::METHODS) as $method) {
            $data = $this->data(['metodo' => $method, 'banco' => 'BCP', 'cuenta_destino' => '987654321', 'referencia' => 'SIN-VOUCHER-'.$method]);
            $this->post(route('commercial.sales.payment', $sale), $data)->assertSessionHasNoErrors();
            $payment = $sale->payments()->latest('id')->firstOrFail();
            $this->assertNull($payment->sustento_contenido);
            $this->assertSame('PENDIENTE', $payment->estado);
            $this->patch(route('commercial.sales.payment.review', [$sale, $payment]), ['decision' => 'CONFIRMADO', 'confirmacion' => 1])->assertSessionHasNoErrors();
            $this->get(route('commercial.sales.receipt', [$sale, $payment]))->assertOk();
        }
        $this->assertSame('500.00', $sale->refresh()->total_pagado);
        $this->assertDatabaseCount('lot_payments', 5);
    }

    public function test_duplicate_operation_across_sales_is_blocked_and_rejected_operation_can_be_corrected(): void
    {
        $admin = User::factory()->create(['role' => 'ADMINISTRADOR']);
        $sale = $this->purchase($admin);
        $other = $this->purchase($admin, '72648391');
        $data = $this->data(['metodo' => 'TRANSFERENCIA', 'banco' => 'BCP', 'cuenta_destino' => '123456789', 'referencia' => 'OP-001']);
        $payment = app(RecordLotPayment::class)->record($sale, $data, $admin->id);
        try {
            app(RecordLotPayment::class)->record($other, [...$data, 'token' => (string) Str::uuid(), 'metodo' => 'DEPOSITO', 'banco' => ' bcp '], $admin->id);
            $this->fail('Se permitió reutilizar una operación.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('referencia', $exception->errors());
        }
        app(ReviewLotPayment::class)->review($payment, 'RECHAZADO', $admin->id, 'Compra incorrecta');
        $corrected = app(RecordLotPayment::class)->record($other, [...$data, 'token' => (string) Str::uuid()], $admin->id);
        $this->assertSame('PENDIENTE', $corrected->estado);
        $this->assertSame('RECHAZADO', $payment->refresh()->estado);
    }

    public function test_confirmation_rechecks_current_balance_and_rolls_back_if_another_payment_used_it(): void
    {
        $admin = User::factory()->create(['role' => 'ADMINISTRADOR']);
        $sale = $this->purchase($admin);
        $first = app(RecordLotPayment::class)->record($sale, $this->data(['monto' => '900.00']), $admin->id);
        $second = app(RecordLotPayment::class)->record($sale, $this->data(['monto' => '200.00']), $admin->id);
        app(ReviewLotPayment::class)->review($first, 'CONFIRMADO', $admin->id);
        $this->actingAs($admin)->patch(route('commercial.sales.payment.review', [$sale, $second]), ['decision' => 'CONFIRMADO', 'confirmacion' => 1])->assertSessionHasErrors('pago');
        $this->assertSame('PENDIENTE', $second->refresh()->estado);
        $this->assertSame('100.00', $sale->refresh()->saldo);
        $this->assertDatabaseCount('payment_allocations', 1);
        $this->assertNull($second->reviewed_at);
    }
}
