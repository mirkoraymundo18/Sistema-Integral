<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\LandLot;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HostedDemoTest extends TestCase
{
    use RefreshDatabase;

    private function enableDemo(): void
    {
        config([
            'hosted_demo.enabled' => true,
            'hosted_demo.admin_password' => 'Admin-test-password-only-2026',
            'hosted_demo.worker_password' => 'Worker-test-password-only-2026',
        ]);
    }

    public function test_demo_is_disabled_by_default_and_rejects_weak_or_shared_passwords(): void
    {
        $this->artisan('demo:preparar-hosting')->assertSuccessful();
        $this->assertDatabaseCount('users', 0);
        $this->enableDemo();
        config(['hosted_demo.admin_password' => 'short']);
        $this->artisan('demo:preparar-hosting')->assertFailed();
        $this->assertDatabaseCount('users', 0);
        config(['hosted_demo.admin_password' => config('hosted_demo.worker_password')]);
        $this->artisan('demo:preparar-hosting')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_fictitious_demo_is_initialized_once_with_private_passwords_and_valid_stock_history(): void
    {
        $this->enableDemo();
        $this->artisan('demo:preparar-hosting')->assertSuccessful();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('land_lots', 6);
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('products', 3);
        $this->assertDatabaseCount('kardex_movements', 3);
        $worker = User::where('role', 'OPERADOR')->sole();
        $hash = $worker->password;
        $this->assertTrue(Hash::check('Worker-test-password-only-2026', $hash));
        $this->assertFalse(Hash::check('DemoMovil2026!', $hash));
        $this->assertSame('70000052', $worker->dni);
        $this->assertSame('70000061', Client::sole()->dni);
        $this->assertSame(6, LandLot::where('estado', 'DISPONIBLE')->count());
        foreach (Product::with('kardexMovements')->get() as $product) {
            $this->assertSame((float) $product->stock_actual, (float) $product->kardexMovements->sum('cantidad'));
        }

        config(['hosted_demo.worker_password' => 'New-password-should-not-reset-2026']);
        $this->artisan('demo:preparar-hosting')->assertSuccessful();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('products', 3);
        $this->assertSame($hash, $worker->fresh()->password);
        $this->postJson('/api/mobile/login', ['email' => $worker->dni, 'password' => 'Worker-test-password-only-2026', 'device_name' => 'Android'])->assertOk();
    }

    public function test_existing_data_is_preserved_instead_of_creating_or_resetting_accounts(): void
    {
        $this->enableDemo();
        $existing = User::factory()->create();
        $hash = $existing->password;
        $this->artisan('demo:preparar-hosting')->assertSuccessful();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('clients', 0);
        $this->assertSame($hash, $existing->fresh()->password);
    }

    public function test_hosted_demo_adds_security_headers_and_shows_no_passwords_on_login(): void
    {
        $this->enableDemo();
        $this->withoutVite()->get('https://localhost/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000')
            ->assertSee('Almacén Central · Acceso del personal autorizado')
            ->assertDontSee('Usa únicamente datos ficticios')
            ->assertDontSee('Admin-test-password-only-2026')
            ->assertDontSee('Worker-test-password-only-2026');
    }
}
