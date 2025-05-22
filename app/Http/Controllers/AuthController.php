<?php
  
namespace App\Http\Controllers;
  
use Validator;
use App\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
  
  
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
        \Log::info('Iniciando proceso de login');
        $credentials = request(['email', 'password']);
        \Log::info('Credenciales recibidas:', ['email' => $credentials['email']]);
  
        try {
            // Verificar si el usuario existe
            $user = User::where('email', $credentials['email'])->first();
            if (!$user) {
                \Log::error('Usuario no encontrado en la base de datos');
                return response()->json(['error' => 'Usuario no encontrado'], 401);
            }
            \Log::info('Usuario encontrado en la base de datos', ['user_id' => $user->id]);

            // Intentar autenticación
            if (! $token = auth()->attempt($credentials)) {
                \Log::error('Falló el intento de autenticación - Credenciales inválidas');
                return response()->json(['error' => 'Credenciales inválidas'], 401);
            }
            \Log::info('Autenticación exitosa, token generado');
            return $this->respondWithToken($token);
        } catch (\Exception $e) {
            \Log::error('Error en el proceso de login: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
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
            \Log::info('Iniciando respuesta con token');
            $user = auth('api')->user();
            \Log::info('Usuario autenticado:', ['id' => $user->id, 'email' => $user->email]);
            
            $permissions = $user->getAllPermissions()->map(function($permission) {
                return $permission->name;
            });
            \Log::info('Permisos del usuario:', ['permissions' => $permissions->toArray()]);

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
                        "name" => $user->sucursale->name ?? null,
                    ],
                    "role" => [
                        "id" => $user->role->id ?? null,
                        "name" => $user->role->name ?? null
                    ],
                    "permissions" => $permissions,
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('Error en respondWithToken: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            throw $e;
        }
    }
}