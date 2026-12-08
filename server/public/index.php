<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

use App\Config;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\PairingController;
use App\Controllers\UserController;
use App\Http;
use App\Router;

Http::applyCors();

$router = new Router();

// Public & health routes
$router->get('/health', [PairingController::class, 'health']);
$router->get('/genres', [PairingController::class, 'genres']);
$router->get('/pairing', [PairingController::class, 'pairing']);

// Auth
$router->post('/auth/register', [AuthController::class, 'register']);
$router->post('/auth/login', [AuthController::class, 'login']);

// Authenticated user routes
$router->get('/movies/search', [PairingController::class, 'searchMovies']);
$router->get('/favorites', [UserController::class, 'favorites']);
$router->post('/favorites', [UserController::class, 'addFavorite']);
$router->delete('/favorites/:id', [UserController::class, 'deleteFavorite']);
$router->get('/history', [UserController::class, 'history']);
$router->post('/ratings', [UserController::class, 'rate']);

// Admin routes
$router->get('/admin/users', [AdminController::class, 'users']);
$router->put('/admin/users/:id', [AdminController::class, 'updateUser']);
$router->delete('/admin/users/:id', [AdminController::class, 'deleteUser']);

$router->get('/admin/genres', [AdminController::class, 'genres']);
$router->post('/admin/genres', [AdminController::class, 'createGenre']);
$router->put('/admin/genres/:id', [AdminController::class, 'updateGenre']);
$router->delete('/admin/genres/:id', [AdminController::class, 'deleteGenre']);

$router->get('/admin/foods', [AdminController::class, 'foods']);
$router->post('/admin/foods', [AdminController::class, 'createFood']);
$router->put('/admin/foods/:id', [AdminController::class, 'updateFood']);
$router->delete('/admin/foods/:id', [AdminController::class, 'deleteFood']);

$router->get('/admin/pairs', [AdminController::class, 'pairs']);
$router->post('/admin/pairs', [AdminController::class, 'createPair']);
$router->delete('/admin/pairs/:id', [AdminController::class, 'deletePair']);

$router->get('/admin/stats', [AdminController::class, 'stats']);

$rawPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = rawurldecode($rawPath);

if ($path === '/api') {
    $path = '/';
} elseif (str_starts_with($path, '/api/')) {
    $path = substr($path, 4);
} else {
    $scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    if ($scriptDir !== '' && $scriptDir !== '/' && str_starts_with($path, $scriptDir)) {
        $path = substr($path, strlen($scriptDir)) ?: '/';
    }
}

try {
    $router->dispatch((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path);
} catch (Throwable $e) {
    error_log('[MovieSnack 500] ' . $e->getMessage());
    $message = Config::bool('APP_DEBUG', false)
        ? 'Внутренняя ошибка сервера: ' . $e->getMessage()
        : 'Внутренняя ошибка сервера';
    Http::error($message, 500);
}
