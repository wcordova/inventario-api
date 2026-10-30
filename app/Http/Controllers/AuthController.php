<?php
  
namespace App\Http\Controllers;
  
use Validator;
use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
  
class AuthController extends Controller
{
    /**
     * Register a User.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function register() {
        Gate::authorize('create',User::class);
        
        $validator = Validator::make(request()->all(), [
            'name' => 'required',
            'email' => 'required|email|unique:users',
            'password' => 'required|min:8',
        ]);
  
        if($validator->fails()){
            return response()->json($validator->errors()->toJson(), 400);
        }
  
        $user = new User;
        $user->name = request()->name;
        $user->email = request()->email;
        $user->password = bcrypt(request()->password);
        $user->save();
  
        return response()->json($user, 201);
    }
  
  
    /**
     * Get a JWT via given credentials.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function login()
    {
        $tenantName = request()->tenant;
        Log::info('Iniciando proceso de login', ['tenant' => $tenantName]);
        $credentials = request(['email', 'password']);

        if (empty($credentials['email']) || empty($credentials['password'])) {
            return response()->json(['error' => 'Email y password son requeridos'], 422);
        }

        Log::info('Credenciales recibidas:', ['email' => $credentials['email'], 'tenant' => $tenantName]);
  
        try {
            // Verificar si el usuario existe
            $user = User::where('email', $credentials['email'])->first();
                       
            if (!$user) {
                Log::error('Usuario no encontrado en la base de datos', ['tenant' => $tenantName]);
                return response()->json(['error' => 'Usuario no encontrado'], 401);
            }
            Log::info('Usuario encontrado en la base de datos', ['user_id' => $user->id, 'tenant' => $tenantName]);

            // Intentar autenticación
            if (! $token = auth()->attempt($credentials)) {
                Log::error('Falló el intento de autenticación - Credenciales inválidas', ['tenant' => $tenantName]);
                return response()->json(['error' => 'Credenciales inválidas'], 401);
            }
            Log::info('Autenticación exitosa, token generado', ['tenant' => $tenantName]);
            return $this->respondWithToken($token);
        } catch (\Exception $e) {
            Log::error('Error en el proceso de login: ' . $e->getMessage(), ['tenant' => $tenantName]);
            Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json(['error' => 'Error en el proceso de autenticación', 'message' => $e->getMessage()], 500);
        }
    }
  
    /**
     * Get the authenticated User.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function me()
    {
        return response()->json(auth()->user());
    }
  
    /**
     * Log the user out (Invalidate the token).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        auth()->logout();
  
        return response()->json(['message' => 'Successfully logged out']);
    }
  
    /**
     * Refresh a token.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        return $this->respondWithToken(auth()->refresh());
    }
  
    /**
     * Get the token array structure.
     *
     * @param  string $token
     *
     * @return \Illuminate\Http\JsonResponse
     */
    protected function respondWithToken($token)
    {
        try {
            $tenantName = request()->tenant;
            Log::info('Iniciando respuesta con token', ['tenant' => $tenantName]);
            $user = auth('api')->user();
            Log::info('Usuario autenticado:', [
                'id' => $user->id, 
                'email' => $user->email,
                'tenant' => $tenantName
            ]);
            
            // Obtener permisos directamente de la base de datos
            $permissions = DB::table($tenantName . '.permissions')
                ->join($tenantName . '.model_has_permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
                ->where('model_has_permissions.model_id', $user->id)
                //->where('model_has_permissions.model_type', get_class($user))
                ->pluck('permissions.name');

            Log::info('Permisos del usuario:', ['permissions' => $permissions->toArray(), 'tenant' => $tenantName]);

            // Obtener sucursal directamente de la base de datos
            $sucursale = null;
            if ($user->sucursale_id) {
                $sucursale = DB::table($tenantName . '.sucursales')
                    ->where('id', $user->sucursale_id)
                    ->whereNull('deleted_at')
                    ->first();
            }

            // Obtener rol directamente de la base de datos
            $role = null;
            if ($user->role_id) {
                $role = DB::table($tenantName . '.roles')
                    ->where('id', $user->role_id)
                    ->first();
            }

            return response()->json([
                'access_token' => $token,
                'token_type' => 'bearer',
                'expires_in' => auth('api')->factory()->getTTL() * 60,
                "user" => [
                    "full_name" => $user->name . ' ' . ($user->surname ?? ''),
                    "email" => $user->email,
                    "avatar" => $user->avatar ? env("APP_URL") . "storage/" . $user->avatar : null,
                    "sucursale_id" => $user->sucursale_id,
                    "sucursale" => [
                        "name" => $sucursale->name ?? null,
                    ],
                    "role" => [
                        "id" => $role->id ?? null,
                        "name" => $role->name ?? null
                    ],
                    "permissions" => $permissions,
                    "tenant" => $tenantName
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error en respondWithToken: ' . $e->getMessage(), ['tenant' => $tenantName]);
            Log::error('Stack trace: ' . $e->getTraceAsString());
            throw $e;
        }
    }
}