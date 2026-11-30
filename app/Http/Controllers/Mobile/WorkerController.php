<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\CreateLotReservation;
use App\Actions\ExpireLotReservations;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\LandLot;
use App\Models\LotReservation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkerController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|string|max:255',
            'password' => 'required|string|max:1024',
            'device_name' => 'required|string|max:80',
        ]);
        $identifier = trim($data['email']);
        $key = 'mobile-login:'.hash('sha256', Str::lower($identifier).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Demasiados intentos. Espera un minuto.'], 429);
        }

        $field = preg_match('/\A[0-9]{8}\z/', $identifier) ? 'dni' : 'email';
        $user = User::where($field, $identifier)->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'El DNI o correo y la contraseña no coinciden.']);
        }
        abort_unless($user->role === 'OPERADOR', 403, 'Ingresa desde la web con tu cuenta de administrador.');
        RateLimiter::clear($key);

        $expiresAt = now()->addHours(12);
        $token = $user->createToken($data['device_name'], ['mobile:worker'], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $user->only(['id', 'name', 'role']),
        ])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->only(['id', 'name', 'role'])]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function lots(Request $request, ExpireLotReservations $expire): JsonResponse
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:100000']);
        $expire->run();
        $lots = LandLot::with('project:id,nombre')->orderBy('real_estate_project_id')
            ->orderBy('manzana')->orderBy('numero')->orderBy('id')->paginate(20);
        $lots->through(fn (LandLot $lot): array => [
            ...$lot->only(['id', 'manzana', 'numero', 'area_m2', 'precio_total', 'moneda', 'estado']),
            'proyecto' => $lot->project->nombre,
        ]);

        return response()->json($lots);
    }

    public function clients(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => 'sometimes|integer|min:1|max:100000', 'search' => 'nullable|string|max:120']);
        $clients = Client::query()->when($data['search'] ?? null, function ($query, $search): void {
            $query->where(fn ($query) => $query->where('dni', $search)
                ->orWhereLike('nombres', "%{$search}%")->orWhereLike('apellidos', "%{$search}%"));
        })->orderBy('apellidos')->orderBy('nombres')->orderBy('id')
            ->paginate(20, ['id', 'dni', 'nombres', 'apellidos', 'telefono']);

        return response()->json($clients);
    }

    public function storeClient(Request $request): JsonResponse
    {
        $data = $request->validate([
            'dni' => ['required', 'string', 'regex:/\A[0-9]{8}\z/', Rule::unique('clients')],
            'nombres' => 'required|string|max:100',
            'apellidos' => 'required|string|max:120',
            'telefono' => 'nullable|string|max:30',
        ], ['dni.regex' => 'El DNI debe tener exactamente 8 dígitos.']);
        $client = new Client($data);
        $client->created_by = $request->user()->id;
        $client->save();

        return response()->json(['data' => $client->only(['id', 'dni', 'nombres', 'apellidos', 'telefono'])], 201);
    }

    public function reservations(Request $request, ExpireLotReservations $expire): JsonResponse
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:100000']);
        $expire->run();
        $reservations = LotReservation::where('created_by', $request->user()->id)->latest('id')->paginate(20);
        $reservations->through(fn (LotReservation $reservation): array => $this->reservationData($reservation));

        return response()->json($reservations);
    }

    public function storeReservation(Request $request, CreateLotReservation $create): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|uuid',
            'land_lot_id' => 'required|integer|exists:land_lots,id',
            'client_dni' => ['required', 'string', 'regex:/\A[0-9]{8}\z/'],
            'fecha_vencimiento' => 'required|date_format:Y-m-d|after_or_equal:'.now('America/Lima')->toDateString(),
            'precio_acordado' => 'required|numeric|decimal:0,2|min:0.01|max:999999999999.99',
            'condiciones' => 'nullable|string|max:2000',
        ]);
        $client = Client::where('dni', $data['client_dni'])->first();
        if (! $client) {
            throw ValidationException::withMessages(['client_dni' => 'Primero registra al cliente con ese DNI.']);
        }
        $previous = LotReservation::where('token', $data['token'])->first();
        if ($previous && (int) $previous->created_by !== (int) $request->user()->id) {
            throw ValidationException::withMessages(['token' => 'Abre de nuevo el formulario para registrar tu reserva.']);
        }
        $reservation = $create->create([...$data, 'client_id' => $client->id], $request->user()->id);

        return response()->json(['data' => $this->reservationData($reservation)], $previous ? 200 : 201);
    }

    private function reservationData(LotReservation $reservation): array
    {
        $lot = $reservation->ficha_lote;

        return [
            ...$reservation->only(['id', 'estado', 'moneda', 'precio_acordado']),
            'codigo' => $reservation->codigo,
            'cliente' => $reservation->ficha_cliente['nombre'],
            'lote' => $lot['proyecto'].' · '.$lot['manzana'].'-'.$lot['numero'],
            'fecha_vencimiento' => $reservation->vence_en->copy()->timezone('America/Lima')->subSecond()->toDateString(),
        ];
    }
}
