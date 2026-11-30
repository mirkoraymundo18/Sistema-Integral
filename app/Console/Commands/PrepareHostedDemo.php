<?php

namespace App\Console\Commands;

use App\Actions\CreateCatalogProduct;
use App\Actions\RecordKardexMovement;
use App\Models\Client;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\RealEstateProject;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class PrepareHostedDemo extends Command
{
    protected $signature = 'demo:preparar-hosting';

    protected $description = 'Preparar datos ficticios en una base nueva dedicada a la demostración alojada';

    public function handle(CreateCatalogProduct $createProduct, RecordKardexMovement $record): int
    {
        if (! config('hosted_demo.enabled')) {
            $this->info('La preparación de la demo está desactivada.');

            return self::SUCCESS;
        }
        if (! app()->environment('testing') && (config('database.default') !== 'pgsql' || ! app()->environment('production'))) {
            $this->error('La demo alojada exige producción y PostgreSQL en una base nueva dedicada.');

            return self::FAILURE;
        }
        $passwords = Validator::make([
            'admin' => config('hosted_demo.admin_password'),
            'worker' => config('hosted_demo.worker_password'),
        ], ['admin' => 'required|string|min:20|max:128', 'worker' => 'required|string|min:20|max:128|different:admin']);
        if ($passwords->fails()) {
            $this->error('Configura dos contraseñas privadas diferentes de al menos 20 caracteres.');

            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($createProduct, $record, $passwords): bool {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(20261129, 1)');
            }
            if (User::withTrashed()->exists() || Client::exists() || RealEstateProject::exists() || Product::withTrashed()->exists()) {
                return false;
            }

            $users = [];
            foreach ([['admin', 'Administrador de presentación', 'admin.presentacion@leidy.test', '70000051', 'ADMINISTRADOR'],
                ['worker', 'Trabajador de presentación', 'trabajador.presentacion@leidy.test', '70000052', 'OPERADOR']] as [$key, $name, $email, $dni, $role]) {
                $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make($passwords->validated()[$key])]);
                $user->forceFill(['dni' => $dni, 'role' => $role, 'email_verified_at' => now()])->save();
                $users[$key] = $user;
            }

            $project = RealEstateProject::create(['nombre' => 'Los Jardines · Demostración', 'ubicacion' => 'Proyecto ficticio para exposición']);
            foreach (range(1, 6) as $number) {
                $project->lots()->forceCreate([
                    'manzana' => 'A', 'numero' => str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                    'area_m2' => 120, 'precio_total' => 50000, 'moneda' => 'PEN',
                    'estado' => 'DISPONIBLE', 'updated_by' => $users['admin']->id,
                ]);
            }
            $client = new Client(['dni' => '70000061', 'nombres' => 'Cliente', 'apellidos' => 'Ficticio de presentación']);
            $client->created_by = $users['worker']->id;
            $client->save();

            $family = ProductFamily::firstOrCreate(['prefijo' => 'DEM'], ['nombre' => 'Materiales de demostración']);
            $unit = MeasurementUnit::firstOrCreate(['simbolo' => 'und.demo'], ['nombre' => 'Unidad de demostración', 'permite_decimales' => false]);
            foreach ([['Casco de obra · Demo', 35, 12], ['Cono de seguridad · Demo', 28, 3], ['Guante de trabajo · Demo', 15, 20]] as [$name, $price, $quantity]) {
                $product = $createProduct->create([
                    'nombre' => $name, 'descripcion' => 'Dato ficticio de presentación',
                    'stock_actual' => 0, 'precio_unitario' => $price, 'stock_minimo' => 5,
                    'product_family_id' => $family->id, 'measurement_unit_id' => $unit->id,
                ]);
                $record->record($product, ['tipo' => 'ENTRADA', 'cantidad' => $quantity, 'precio_unitario' => $price, 'motivo_o_proyecto' => 'Existencias ficticias iniciales'], $users['admin']->id);
            }

            return true;
        }, 3);
        $this->info($created ? 'Demo creada con datos ficticios y contraseñas privadas.' : 'La base ya contiene registros; no se modificaron cuentas ni datos existentes.');

        return self::SUCCESS;
    }
}
