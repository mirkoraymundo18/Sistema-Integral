<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\RealEstateProject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MobileDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || config('database.default') !== 'sqlite'
            || basename(config('database.connections.sqlite.database')) !== 'mobile-demo.sqlite') {
            throw new \RuntimeException('La demo solo se permite en la base SQLite aislada mobile-demo.sqlite y entorno local.');
        }

        $worker = User::firstOrCreate(['email' => 'trabajador.demo@leidy.test'], [
            'name' => 'Trabajador Demo', 'password' => Hash::make('DemoMovil2026!'),
        ]);
        if ($worker->wasRecentlyCreated) {
            $worker->forceFill(['dni' => '70000031', 'role' => 'OPERADOR', 'email_verified_at' => now()])->save();
        }
        $admin = User::firstOrCreate(['email' => 'admin.demo@leidy.test'], [
            'name' => 'Administrador Demo', 'password' => Hash::make('DemoMovil2026!'),
        ]);
        if ($admin->wasRecentlyCreated) {
            $admin->forceFill(['dni' => '70000032', 'role' => 'ADMINISTRADOR', 'email_verified_at' => now()])->save();
        }
        $project = RealEstateProject::firstOrCreate(['nombre' => 'Los Jardines · Demostración'], ['ubicacion' => 'Lima · Datos ficticios']);
        foreach (['01', '02', '03'] as $number) {
            if (! $project->lots()->where('manzana', 'A')->where('numero', $number)->exists()) {
                $project->lots()->forceCreate([
                    'manzana' => 'A', 'numero' => $number, 'area_m2' => 120,
                    'precio_total' => 50000, 'moneda' => 'PEN', 'estado' => 'DISPONIBLE', 'updated_by' => $admin->id,
                ]);
            }
        }
        $client = Client::firstOrNew(['dni' => '70000041']);
        if (! $client->exists) {
            $client->fill(['nombres' => 'Cliente', 'apellidos' => 'Ficticio Demo', 'telefono' => '900000000']);
            $client->created_by = $worker->id;
            $client->save();
        }
    }
}
