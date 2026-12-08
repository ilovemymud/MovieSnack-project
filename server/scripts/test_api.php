<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8000/api', '/');
$passed = 0;

function request(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : '',
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ]);

    $raw = @file_get_contents($url, false, $context);
    if ($raw === false) {
        throw new RuntimeException("Не удалось выполнить запрос {$method} {$url}");
    }

    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $line, $m)) {
            $status = (int) $m[1];
        }
    }

    $json = json_decode($raw, true);
    return [$status, $json, $raw];
}

function assertTrue(bool $cond, string $message): void
{
    global $passed;
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    $passed++;
    echo "[PASS] {$message}\n";
}

echo "Тестирование API: {$baseUrl}\n";

// 1. Health
[$st, $data] = request('GET', $baseUrl . '/health');
assertTrue($st === 200 && ($data['db'] ?? '') === 'ok', 'GET /health -> db ok');

// 2. Genres
[$st, $genres] = request('GET', $baseUrl . '/genres');
assertTrue($st === 200 && is_array($genres) && count($genres) >= 6, 'GET /genres возвращает список жанров');
$firstGenreId = (int) $genres[0]['id'];

// 3. Guest pairing + exclude
[$st, $pair1] = request('GET', $baseUrl . '/pairing?genre_id=' . $firstGenreId);
assertTrue($st === 200 && isset($pair1['food']['id']) && !isset($pair1['history_id']), 'GET /pairing (гость)');

[$st, $pair2] = request('GET', $baseUrl . '/pairing?genre_id=' . $firstGenreId . '&exclude=' . $pair1['food']['id']);
assertTrue($st === 200 && $pair2['food']['id'] !== $pair1['food']['id'], 'GET /pairing с exclude возвращает другое блюдо');

// 4. Register user
$testEmail = 'autotest_' . time() . '_' . random_int(100, 999) . '@mail.ru';
[$st, $reg] = request('POST', $baseUrl . '/auth/register', ['email' => $testEmail, 'password' => 'secret123']);
assertTrue($st === 201 && !empty($reg['token']) && ($reg['user']['role'] ?? '') === 'user', 'POST /auth/register');
$userToken = $reg['token'];
$testUserId = (int) $reg['user']['id'];

// 5. Search movies
[$st, $movies] = request('GET', $baseUrl . '/movies/search?q=' . rawurlencode('Шрек'), null, $userToken);
assertTrue($st === 200 && count($movies) >= 1 && $movies[0]['title'] === 'Шрек', 'GET /movies/search?q=Шрек');

// 6. Auth pairing + history + rating
[$st, $authPair] = request('GET', $baseUrl . '/pairing?genre_id=' . $firstGenreId, null, $userToken);
assertTrue($st === 200 && isset($authPair['history_id']), 'GET /pairing (авторизованный) создаёт history_id');
$historyId = (int) $authPair['history_id'];
$foodId = (int) $authPair['food']['id'];

[$st, $rate] = request('POST', $baseUrl . '/ratings', ['history_id' => $historyId, 'value' => 5], $userToken);
assertTrue($st === 200 && ($rate['ok'] ?? false) === true, 'POST /ratings');

[$st, $history] = request('GET', $baseUrl . '/history', null, $userToken);
assertTrue($st === 200 && count($history) >= 1 && $history[0]['id'] === $historyId && $history[0]['rating'] === 5, 'GET /history содержит оценку');

// 7. Favorites CRUD
[$st, $favAdd] = request('POST', $baseUrl . '/favorites', ['food_id' => $foodId], $userToken);
assertTrue($st === 201 && ($favAdd['ok'] ?? false) === true, 'POST /favorites');

[$st, $favDup] = request('POST', $baseUrl . '/favorites', ['food_id' => $foodId], $userToken);
assertTrue($st === 422, 'POST /favorites дубликат -> 422');

[$st, $favs] = request('GET', $baseUrl . '/favorites', null, $userToken);
assertTrue($st === 200 && count($favs) === 1 && $favs[0]['food']['id'] === $foodId, 'GET /favorites');

[$st, $favDel] = request('DELETE', $baseUrl . '/favorites/' . $favs[0]['id'], null, $userToken);
assertTrue($st === 200 && ($favDel['ok'] ?? false) === true, 'DELETE /favorites/:id');

// 8. RBAC check
[$st] = request('GET', $baseUrl . '/admin/stats', null, $userToken);
assertTrue($st === 403, 'GET /admin/stats для user -> 403');

// 9. Admin login + CRUD + cleanup
[$st, $adminLogin] = request('POST', $baseUrl . '/auth/login', ['email' => 'admin@mail.ru', 'password' => 'admin123']);
assertTrue($st === 200 && ($adminLogin['user']['role'] ?? '') === 'admin', 'POST /auth/login (admin)');
$adminToken = $adminLogin['token'];

[$st, $newGenre] = request('POST', $baseUrl . '/admin/genres', ['name' => 'ТестЖанр_' . time()], $adminToken);
assertTrue($st === 201 && isset($newGenre['id']), 'POST /admin/genres');

[$st, $newFood] = request('POST', $baseUrl . '/admin/foods', ['name' => 'ТестБлюдо_' . time()], $adminToken);
assertTrue($st === 201 && isset($newFood['id']), 'POST /admin/foods');

[$st] = request('POST', $baseUrl . '/admin/pairs', ['genre_id' => $newGenre['id'], 'food_id' => $newFood['id']], $adminToken);
assertTrue($st === 201, 'POST /admin/pairs');

[$st, $pairs] = request('GET', $baseUrl . '/admin/pairs', null, $adminToken);
$createdPairId = null;
foreach ($pairs as $p) {
    if ($p['genre']['id'] === $newGenre['id'] && $p['food']['id'] === $newFood['id']) {
        $createdPairId = $p['id'];
        break;
    }
}
assertTrue($createdPairId !== null, 'GET /admin/pairs содержит созданную связь');

[$st] = request('DELETE', $baseUrl . '/admin/pairs/' . $createdPairId, null, $adminToken);
assertTrue($st === 200, 'DELETE /admin/pairs/:id');

[$st] = request('DELETE', $baseUrl . '/admin/foods/' . $newFood['id'], null, $adminToken);
assertTrue($st === 200, 'DELETE /admin/foods/:id');

[$st] = request('DELETE', $baseUrl . '/admin/genres/' . $newGenre['id'], null, $adminToken);
assertTrue($st === 200, 'DELETE /admin/genres/:id');

[$st, $stats] = request('GET', $baseUrl . '/admin/stats', null, $adminToken);
assertTrue($st === 200 && isset($stats['users'], $stats['genres'], $stats['foods'], $stats['pairs']), 'GET /admin/stats');

// Cleanup test user
[$st] = request('DELETE', $baseUrl . '/admin/users/' . $testUserId, null, $adminToken);
assertTrue($st === 200, 'DELETE /admin/users/:id (очистка тестового пользователя)');

echo "\nВсе проверки пройдены ({$passed}/{$passed}).\n";
