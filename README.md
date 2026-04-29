Here's a complete step-by-step guide to build a **Product API with JWT Authentication** in Laravel 13.

---

## Step 1 — Create Laravel Project

```bash
composer create-project laravel/laravel product-jwt-api
cd product-jwt-api
```

---

## Step 2 — Install JWT Package

```bash
composer require tymon/jwt-auth
```

---

## Step 3 — Publish JWT Config

```bash
php artisan vendor:publish --provider="Tymon\JWTAuth\Providers\LaravelServiceProvider"
```

This creates `config/jwt.php`.

---

## Step 4 — Generate JWT Secret Key

```bash
php artisan jwt:secret
```

This adds `JWT_SECRET=xxxxx` to your `.env` file automatically.

---

## Step 5 — Configure the `User` Model

**`app/Models/User.php`**
```php
<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // ── JWT required methods ──────────────────────────

    // Return the unique identifier for the JWT
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    // Return custom claims array to merge into JWT payload
    public function getJWTCustomClaims(): array
    {
        return [];
    }
}
```

---

## Step 6 — Configure `auth.php` Guard

**`config/auth.php`**
```php
'defaults' => [
    'guard'     => 'api',       // ← set api as default
    'passwords' => 'users',
],

'guards' => [
    'web' => [
        'driver'   => 'session',
        'provider' => 'users',
    ],

    'api' => [
        'driver'   => 'jwt',    // ← jwt driver
        'provider' => 'users',
    ],
],
```

---

## Step 7 — Create Product Migration & Model

```bash
php artisan make:model Product -m
```

**`database/migrations/xxxx_create_products_table.php`**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('stock')->default(0);
            $table->string('category')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
```

```bash
php artisan migrate
```

**`app/Models/Product.php`**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'price',
        'stock',
        'category',
        'image',
        'is_active',
    ];

    protected $casts = [
        'price'     => 'float',
        'stock'     => 'integer',
        'is_active' => 'boolean',
    ];

    // ── Relationships ─────────────────────────────────

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
```

Add `products()` relation to `User` model:

```php
// Inside app/Models/User.php
public function products()
{
    return $this->hasMany(Product::class);
}
```

---

## Step 8 — Create API Resource

```bash
php artisan make:resource ProductResource
```

**`app/Http/Resources/ProductResource.php`**
```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'price'       => number_format($this->price, 2),
            'stock'       => $this->stock,
            'category'    => $this->category,
            'image'       => $this->image
                                ? asset('storage/' . $this->image)
                                : null,
            'is_active'   => $this->is_active,
            'owner'       => [
                'id'   => $this->user->id,
                'name' => $this->user->name,
            ],
            'created_at'  => $this->created_at->toDateTimeString(),
            'updated_at'  => $this->updated_at->toDateTimeString(),
        ];
    }
}
```

---

## Step 9 — Create a Base API Controller

```bash
php artisan make:controller Api/BaseController
```

**`app/Http/Controllers/Api/BaseController.php`**
```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

class BaseController extends Controller
{
    protected function success($data, string $message = 'Success', int $code = 200)
    {
        return response()->json([
            'status'  => true,
            'message' => $message,
            'data'    => $data,
        ], $code);
    }

    protected function error(string $message = 'Error', int $code = 400, $errors = null)
    {
        return response()->json([
            'status'  => false,
            'message' => $message,
            'errors'  => $errors,
        ], $code);
    }
}
```

---

## Step 10 — Create Auth Controller

```bash
php artisan make:controller Api/AuthController
```

**`app/Http/Controllers/Api/AuthController.php`**
```php
<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;

class AuthController extends BaseController
{
    // ── Register ──────────────────────────────────────
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $token = JWTAuth::fromUser($user);

        return $this->success(
            $this->respondWithToken($token, $user),
            'User registered successfully',
            201
        );
    }

    // ── Login ─────────────────────────────────────────
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $credentials = $request->only('email', 'password');

        try {
            if (!$token = JWTAuth::attempt($credentials)) {
                return $this->error('Invalid email or password', 401);
            }
        } catch (JWTException $e) {
            return $this->error('Could not create token', 500);
        }

        return $this->success(
            $this->respondWithToken($token, auth()->user()),
            'Login successful'
        );
    }

    // ── Get Authenticated User ────────────────────────
    public function me()
    {
        return $this->success(auth()->user(), 'Authenticated user');
    }

    // ── Refresh Token ─────────────────────────────────
    public function refresh()
    {
        try {
            $newToken = JWTAuth::parseToken()->refresh();
            return $this->success(
                $this->respondWithToken($newToken, auth()->user()),
                'Token refreshed'
            );
        } catch (JWTException $e) {
            return $this->error('Token cannot be refreshed', 401);
        }
    }

    // ── Logout ────────────────────────────────────────
    public function logout()
    {
        try {
            JWTAuth::parseToken()->invalidate();
            return $this->success(null, 'Logged out successfully');
        } catch (JWTException $e) {
            return $this->error('Failed to logout', 500);
        }
    }

    // ── Helper: Build token response ──────────────────
    private function respondWithToken(string $token, $user): array
    {
        return [
            'user'         => $user,
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => config('jwt.ttl') * 60, // seconds
        ];
    }
}
```

---

## Step 11 — Create Product Controller

```bash
php artisan make:controller Api/ProductController --api
```

**`app/Http/Controllers/Api/ProductController.php`**
```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ProductController extends BaseController
{
    // ── GET /api/products ─────────────────────────────
    public function index(Request $request)
    {
        $query = Product::with('user')->where('is_active', true);

        // Search by name
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        // Filter by category
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        // Sort
        $sortBy  = $request->get('sort_by', 'created_at');
        $sortDir = $request->get('sort_dir', 'desc');
        $query->orderBy($sortBy, $sortDir);

        $products = $query->paginate($request->get('per_page', 10));

        return $this->success(
            ProductResource::collection($products)->response()->getData(true),
            'Products retrieved successfully'
        );
    }

    // ── POST /api/products ────────────────────────────
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
            'price'       => 'required|numeric|min:0',
            'stock'       => 'required|integer|min:0',
            'category'    => 'nullable|string|max:100',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'is_active'   => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $data            = $validator->validated();
        $data['user_id'] = auth()->id();

        // Handle image upload
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')
                                      ->store('products', 'public');
        }

        $product = Product::create($data);

        return $this->success(
            new ProductResource($product->load('user')),
            'Product created successfully',
            201
        );
    }

    // ── GET /api/products/{id} ────────────────────────
    public function show(Product $product)
    {
        return $this->success(
            new ProductResource($product->load('user')),
            'Product retrieved successfully'
        );
    }

    // ── PUT /api/products/{id} ────────────────────────
    public function update(Request $request, Product $product)
    {
        // Only the owner can update
        if ($product->user_id !== auth()->id()) {
            return $this->error('Unauthorized. You do not own this product.', 403);
        }

        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'price'       => 'sometimes|numeric|min:0',
            'stock'       => 'sometimes|integer|min:0',
            'category'    => 'nullable|string|max:100',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'is_active'   => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $data = $validator->validated();

        // Replace image if a new one is uploaded
        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $request->file('image')
                                      ->store('products', 'public');
        }

        $product->update($data);

        return $this->success(
            new ProductResource($product->load('user')),
            'Product updated successfully'
        );
    }

    // ── DELETE /api/products/{id} ─────────────────────
    public function destroy(Product $product)
    {
        // Only the owner can delete
        if ($product->user_id !== auth()->id()) {
            return $this->error('Unauthorized. You do not own this product.', 403);
        }

        // Remove image from storage
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete(); // soft delete

        return $this->success(null, 'Product deleted successfully');
    }

    // ── GET /api/my-products ──────────────────────────
    public function myProducts(Request $request)
    {
        $products = auth()->user()
                          ->products()
                          ->latest()
                          ->paginate($request->get('per_page', 10));

        return $this->success(
            ProductResource::collection($products)->response()->getData(true),
            'Your products retrieved successfully'
        );
    }
}
```

---

## Step 12 — Create JWT Middleware

```bash
php artisan make:middleware JwtMiddleware
```

**`app/Http/Middleware/JwtMiddleware.php`**
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\Exceptions\JWTException;

class JwtMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();

            if (!$user) {
                return response()->json([
                    'status'  => false,
                    'message' => 'User not found',
                ], 404);
            }

        } catch (TokenExpiredException $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Token has expired',
            ], 401);

        } catch (TokenInvalidException $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Token is invalid',
            ], 401);

        } catch (JWTException $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Token is missing',
            ], 401);
        }

        return $next($request);
    }
}
```

Register the middleware in **`bootstrap/app.php`** (Laravel 11+/13):

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias([
        'jwt.auth' => \App\Http\Middleware\JwtMiddleware::class,
    ]);
})
```

---

## Step 13 — Register API Routes

**`routes/api.php`**
```php
<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

// ── Public Routes ─────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login',    [AuthController::class, 'login']);
});

// ── Protected Routes (JWT required) ───────────────────
Route::middleware('jwt.auth')->group(function () {

    // Auth
    Route::prefix('auth')->group(function () {
        Route::get('/me',      [AuthController::class, 'me']);
        Route::post('/refresh',[AuthController::class, 'refresh']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });

    // Products
    Route::apiResource('products', ProductController::class);
    Route::get('/my-products', [ProductController::class, 'myProducts']);
});
```

---

## Step 14 — Update `.env` JWT Settings

```env
JWT_SECRET=your_generated_secret_here   # auto-filled by php artisan jwt:secret
JWT_TTL=60                              # token lifetime in minutes
JWT_REFRESH_TTL=20160                   # refresh window (2 weeks)
JWT_ALGO=HS256
```

---

## Step 15 — Storage Link for Images

```bash
php artisan storage:link
```

---

## Step 16 — Start & Test

```bash
php artisan serve
```

### Register
```http
POST http://127.0.0.1:8000/api/auth/register
Content-Type: application/json

{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "password123",
  "password_confirmation": "password123"
}
```

**Response:**
```json
{
  "status": true,
  "message": "User registered successfully",
  "data": {
    "user": { "id": 1, "name": "John Doe", "email": "john@example.com" },
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGci...",
    "token_type": "bearer",
    "expires_in": 3600
  }
}
```

### Login
```http
POST http://127.0.0.1:8000/api/auth/login
Content-Type: application/json

{
  "email": "john@example.com",
  "password": "password123"
}
```

### Create Product (Authenticated)
```http
POST http://127.0.0.1:8000/api/products
Authorization: Bearer YOUR_JWT_TOKEN
Content-Type: application/json

{
  "name": "iPhone 16 Pro",
  "description": "Latest Apple flagship",
  "price": 1199.99,
  "stock": 100,
  "category": "Electronics"
}
```

### Refresh Token
```http
POST http://127.0.0.1:8000/api/auth/refresh
Authorization: Bearer YOUR_EXPIRED_TOKEN
```

---

## All Endpoints at a Glance

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/auth/register` | ❌ | Register new user |
| POST | `/api/auth/login` | ❌ | Login & get JWT token |
| GET | `/api/auth/me` | ✅ | Get authenticated user |
| POST | `/api/auth/refresh` | ✅ | Refresh JWT token |
| POST | `/api/auth/logout` | ✅ | Invalidate JWT token |
| GET | `/api/products` | ✅ | List all products (with filters) |
| POST | `/api/products` | ✅ | Create a product |
| GET | `/api/products/{id}` | ✅ | Get single product |
| PUT | `/api/products/{id}` | ✅ | Update product (owner only) |
| DELETE | `/api/products/{id}` | ✅ | Delete product (owner only) |
| GET | `/api/my-products` | ✅ | List authenticated user's products |

---

## JWT vs Passport — Quick Comparison

| Feature | JWT (`tymon/jwt-auth`) | Passport |
|---------|----------------------|---------|
| Token storage | Stateless (no DB) | Stored in DB |
| Performance | Faster ✅ | Slower (DB lookup) |
| Token revoke | Blacklist only | Instant ✅ |
| OAuth2 support | ❌ | ✅ |
| Setup complexity | Simple ✅ | More complex |

