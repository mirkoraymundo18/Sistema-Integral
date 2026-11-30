<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\LandLot;
use App\Models\LotReservation;
use App\Models\RealEstateProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileWorkerTest extends TestCase
{
    use RefreshDatabase;

    private function worker(): User
    {
        return User::factory()->create(['role' => 'OPERADOR', 'dni' => '70000031', 'password' => Hash::make('test-password')]);
    }

    private function token(User $user): string
    {
        return $user->createToken('test-phone', ['mobile:worker'], now()->addHour())->plainTextToken;
    }

    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_mobile_requires_authentication_and_valid_worker_credentials(): void
    {
        $this->getJson('/api/mobile/lots')->assertUnauthorized();
        $worker = $this->worker();
        $this->postJson('/api/mobile/login', ['email' => $worker->dni, 'password' => 'wrong', 'device_name' => 'Android'])->assertUnprocessable();
        $response = $this->postJson('/api/mobile/login', ['email' => $worker->dni, 'password' => 'test-password', 'device_name' => 'Android']);
        $response->assertOk()->assertJsonPath('user.role', 'OPERADOR')->assertJsonMissingPath('user.password');
        $token = $response->json('token');
        $this->assertNotSame($token, $worker->tokens()->sole()->token);
        $this->bearer($token)->getJson('/api/mobile/me')->assertOk()->assertJsonPath('user.id', $worker->id);
        $this->bearer($token)->postJson('/api/mobile/logout')->assertOk();
        $this->bearer($token)->getJson('/api/mobile/me')->assertUnauthorized();
    }

    public function test_admin_deleted_changed_role_expired_and_wrong_scope_are_blocked(): void
    {
        $worker = $this->worker();
        $admin = User::factory()->create(['role' => 'ADMINISTRADOR', 'password' => Hash::make('test-password')]);
        $this->postJson('/api/mobile/login', ['email' => $admin->email, 'password' => 'test-password', 'device_name' => 'Android'])->assertForbidden();
        $this->bearer($this->token($admin))->getJson('/api/mobile/lots')->assertForbidden();
        $wrongScope = $worker->createToken('other', ['other'])->plainTextToken;
        $this->bearer($wrongScope)->getJson('/api/mobile/lots')->assertForbidden();
        $expired = $worker->createToken('expired', ['mobile:worker'], now()->subMinute())->plainTextToken;
        $this->bearer($expired)->getJson('/api/mobile/lots')->assertUnauthorized();
        $token = $this->token($worker);
        $worker->role = 'ADMINISTRADOR';
        $worker->save();
        $this->bearer($token)->getJson('/api/mobile/lots')->assertForbidden();
        $worker->delete();
        $this->bearer($token)->getJson('/api/mobile/lots')->assertUnauthorized();
    }

    public function test_client_and_reservation_share_web_data_and_prevent_duplicate_lot_booking(): void
    {
        $worker = $this->worker();
        $token = $this->token($worker);
        $project = RealEstateProject::create(['nombre' => 'Proyecto demo', 'ubicacion' => 'Lima']);
        $lot = $project->lots()->forceCreate(['updated_by' => $worker->id, 'manzana' => 'A', 'numero' => '01', 'area_m2' => 120, 'precio_total' => 50000, 'moneda' => 'PEN', 'estado' => 'DISPONIBLE']);
        $this->bearer($token)->getJson('/api/mobile/lots')->assertOk()->assertJsonPath('data.0.estado', 'DISPONIBLE');
        $client = ['dni' => '07000001', 'nombres' => 'Cliente', 'apellidos' => 'Demostración'];
        $this->bearer($token)->postJson('/api/mobile/clients', $client)->assertCreated()->assertJsonPath('data.dni', '07000001');
        $this->bearer($token)->postJson('/api/mobile/clients', $client)->assertUnprocessable();
        $data = ['token' => (string) Str::uuid(), 'land_lot_id' => $lot->id, 'client_dni' => $client['dni'], 'fecha_vencimiento' => now('America/Lima')->addDay()->toDateString(), 'precio_acordado' => '49500.25'];
        $this->bearer($token)->postJson('/api/mobile/reservations', $data)->assertCreated()->assertJsonPath('data.estado', 'ACTIVA');
        $this->bearer($token)->postJson('/api/mobile/reservations', $data)->assertOk();
        $this->assertDatabaseCount('lot_reservations', 1);
        $this->assertSame('RESERVADO', $lot->fresh()->estado);
        $this->bearer($token)->postJson('/api/mobile/reservations', [...$data, 'token' => (string) Str::uuid()])->assertUnprocessable();
        $this->bearer($token)->getJson('/api/mobile/reservations')->assertOk()->assertJsonCount(1, 'data');
        $other = User::factory()->create(['role' => 'OPERADOR']);
        $this->bearer($this->token($other))->getJson('/api/mobile/reservations')->assertOk()->assertJsonCount(0, 'data');
        $this->bearer($this->token($other))->postJson('/api/mobile/reservations', $data)->assertUnprocessable();

        $admin = User::factory()->create(['role' => 'ADMINISTRADOR']);
        $this->app['auth']->forgetGuards();
        $this->withoutHeader('Authorization')->withoutVite()->actingAs($admin, 'web')
            ->get(route('commercial.reservations.index'))->assertOk()->assertSee(LotReservation::sole()->codigo);
        $this->assertSame($worker->id, Client::sole()->created_by);
    }

    public function test_mobile_token_does_not_authorize_administration_and_login_is_throttled(): void
    {
        $worker = $this->worker();
        $this->bearer($this->token($worker))->getJson('/users')->assertUnauthorized();
        $this->withoutHeader('Authorization');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/mobile/login', ['email' => $worker->dni, 'password' => 'wrong', 'device_name' => 'Android'])->assertUnprocessable();
        }
        $this->postJson('/api/mobile/login', ['email' => $worker->dni, 'password' => 'test-password', 'device_name' => 'Android'])->assertStatus(429);
    }
}
