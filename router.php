<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!is_string($path) || !str_starts_with($path, '/api/')) {
    return false;
}

require __DIR__ . '/config.php';
require __DIR__ . '/session.php';
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function fail(string $message, int $status = 422): never
{
    respond(['error' => $message], $status);
}

function query(PDO $db, string $sql, array $parameters = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}

function input(array $data, string $key, int $min, int $max, bool $trim = true): string
{
    $value = $data[$key] ?? null;
    if (!is_string($value)) fail('Заполните поле «' . $key . '».');
    $value = $trim ? trim($value) : $value;
    if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < $min || mb_strlen($value) > $max) {
        fail("Поле «$key» должно содержать от $min до $max символов.");
    }
    return $value;
}

function email(array $data): string
{
    $value = strtolower(input($data, 'email', 3, 254));
    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) fail('Проверьте адрес электронной почты.');
    return $value;
}

function newPassword(array $data, string $name = 'password'): string
{
    $password = input($data, $name, 8, 72, false);
    if (strlen($password) > 72 || str_contains($password, "\0")) fail('Пароль должен занимать не более 72 байт.');
    if ($password !== ($data['password_confirm'] ?? null)) fail('Пароли должны совпадать.');
    return password_hash($password, PASSWORD_BCRYPT);
}

function requireUser(?array $user, bool $admin = false): array
{
    if (!$user) fail('Сначала войдите в аккаунт.', 401);
    if ($admin && $user['role'] !== 'admin') fail('Доступ только администратору.', 403);
    return $user;
}

function action(PDO $db, int $user, string $label, string $page): void
{
    query($db, 'INSERT INTO user_actions(user_id,action,page) VALUES (?,?,?)', [$user, $label, $page]);
}

function history(string $key, int|string $value): void
{
    $items = array_filter($_SESSION[$key] ?? [], fn ($item) => $item !== $value);
    array_unshift($items, $value);
    $_SESSION[$key] = array_slice($items, 0, 5);
}

function cartRows(PDO $db, int $userId): array
{
    return query($db, 'SELECT p.id,p.name,p.price FROM cart_items c JOIN products p ON p.id=c.product_id WHERE c.user_id=? AND p.available=1 ORDER BY p.id', [$userId])->fetchAll();
}

try {
    $db = connectDatabase();
} catch (PDOException $error) {
    error_log($error->getMessage());
    fail('База недоступна. Запустите MySQL и импортируйте database.sql.', 503);
}

try {
    $method = $_SERVER['REQUEST_METHOD'];
    $route = $method . ' ' . $path;
    if ($route === 'GET /api/health') {
        query($db, 'SELECT 1 FROM categories LIMIT 1');
        respond(['ok' => true]);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '7200');
    session_name('ryadom_session');
    session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_set_save_handler(new DatabaseSession($db), true);
    if (!session_start()) fail('Не удалось открыть сессию.', 503);
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $user = isset($_SESSION['user_id'])
        ? query($db, 'SELECT id,name,email,role,created_at,last_login FROM users WHERE id=?', [$_SESSION['user_id']])->fetch()
        : null;
    $user = $user ?: null;
    $userId = (int) ($user['id'] ?? 0);
    $data = [];
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            fail('Обновите страницу и повторите действие.', 403);
        }
        try {
            $data = json_decode(file_get_contents('php://input', false, null, 0, 65537), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            fail('Некорректный запрос.', 400);
        }
        if (!is_array($data)) fail('Некорректный запрос.', 400);
    }

    switch ($route) {
        case 'GET /api/session':
            respond(['user' => $user, 'csrf' => $_SESSION['csrf']]);
        case 'POST /api/register':
            $name = input($data, 'username', 3, 80);
            if (($data['terms'] ?? '') !== 'on') fail('Примите условия регистрации.');
            query($db, 'INSERT INTO users(name,email,password_hash) VALUES (?,?,?)', [$name, email($data), newPassword($data)]);
            respond(['message' => 'Аккаунт создан. Теперь можно войти.'], 201);
        case 'POST /api/login':
            $record = query($db, 'SELECT id,password_hash FROM users WHERE email=?', [email($data)])->fetch();
            if (!$record || !password_verify(input($data, 'password', 1, 200, false), $record['password_hash'])) {
                fail('Неверный email или пароль.', 401);
            }
            $id = (int) $record['id'];
            query($db, 'UPDATE users SET last_login=CURRENT_TIMESTAMP WHERE id=?', [$id]);
            action($db, $id, 'Вход', 'help');
            if (!session_regenerate_id(true)) fail('Не удалось обновить сессию.', 503);
            $_SESSION['user_id'] = $id;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            if (($data['remember'] ?? '') === 'on') {
                $cookie = session_get_cookie_params();
                setcookie(session_name(), session_id(), [
                    'expires' => time() + 7200, 'path' => '/', 'httponly' => true,
                    'samesite' => 'Lax', 'secure' => $cookie['secure']
                ]);
            }
            respond(['message' => 'Вход выполнен.', 'csrf' => $_SESSION['csrf']]);
        case 'POST /api/logout':
            requireUser($user);
            action($db, $userId, 'Выход', 'account');
            $_SESSION = [];
            session_destroy();
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $cookie['secure']]);
            respond(['message' => 'Вы вышли.']);
        case 'GET /api/profile':
            respond(['profile' => requireUser($user), 'searches' => $_SESSION['searches'] ?? [], 'viewed' => $_SESSION['viewed'] ?? []]);
        case 'PUT /api/profile':
            requireUser($user);
            query($db, 'UPDATE users SET name=?,email=? WHERE id=?', [input($data, 'name', 3, 80), email($data), $userId]);
            action($db, $userId, 'Изменение профиля', 'account');
            respond(['message' => 'Профиль обновлён.']);
        case 'PUT /api/password':
            requireUser($user);
            $hash = query($db, 'SELECT password_hash FROM users WHERE id=?', [$userId])->fetchColumn();
            if (!password_verify(input($data, 'old_password', 1, 200, false), $hash)) fail('Старый пароль не совпадает.');
            query($db, 'UPDATE users SET password_hash=? WHERE id=?', [newPassword($data), $userId]);
            action($db, $userId, 'Смена пароля', 'account');
            respond(['message' => 'Пароль изменён.']);
        case 'POST /api/feedback':
            $topics = ['1' => 'Волонтёрство', '2' => 'Передача вещей', '3' => 'Сотрудничество', '4' => 'Другое'];
            $topic = $topics[input($data, 'subject', 1, 1)] ?? null;
            if (!$topic || ($data['privacy'] ?? '') !== 'on') fail('Выберите тему и подтвердите согласие.');
            $rating = $data['rating'] ?? '';
            if ($rating !== '' && !in_array($rating, ['1','2','3','4','5'], true)) fail('Оценка должна быть от 1 до 5.');
            query($db, 'INSERT INTO feedback(user_id,name,email,subject,message,rating) VALUES (?,?,?,?,?,?)',
                [$userId ?: null, input($data, 'name', 2, 80), email($data), $topic, input($data, 'message', 10, 3000), $rating === '' ? null : (int) $rating]);
            if ($userId) action($db, $userId, 'Отправка обращения', 'help');
            respond(['message' => 'Обращение сохранено.'], 201);
        case 'GET /api/feedback':
            requireUser($user);
            respond(['items' => query($db, 'SELECT subject,message,rating,status,created_at FROM feedback WHERE user_id=? ORDER BY id DESC', [$userId])->fetchAll()]);
        case 'GET /api/actions':
            requireUser($user);
            respond(['items' => query($db, 'SELECT action,page,created_at FROM user_actions WHERE user_id=? ORDER BY id DESC LIMIT 20', [$userId])->fetchAll()]);
        case 'GET /api/search':
        case 'GET /api/programs':
            $term = $route === 'GET /api/search' ? input($_GET, 'q', 2, 100) : '';
            $sql = 'SELECT p.id,p.name,p.short_description,p.description,p.price,p.image,p.category_id,c.name AS category FROM products p JOIN categories c ON c.id=p.category_id WHERE p.available=1';
            $rows = $term === '' ? query($db, $sql . ' ORDER BY c.id,p.id')->fetchAll()
                : query($db, $sql . ' AND (LOCATE(?,p.name)>0 OR LOCATE(?,p.description)>0 OR LOCATE(?,p.short_description)>0) ORDER BY c.id,p.id', [$term,$term,$term])->fetchAll();
            if ($term !== '') history('searches', $term);
            respond(['items' => $rows]);
        case 'POST /api/view':
            $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
            $title = $id ? query($db, 'SELECT name FROM products WHERE id=? AND available=1', [$id])->fetchColumn() : false;
            if (!$title) fail('Программа не найдена.', 404);
            history('viewed', $title);
            respond(['message' => 'Просмотр записан.']);
        case 'GET /api/cart':
            $rows = $user ? cartRows($db, $userId) : [];
            $_SESSION['cart'] = array_column($rows, 'id');
            respond(['items' => $rows]);
        case 'PUT /api/cart':
            requireUser($user);
            $ids = $data['ids'] ?? null;
            if (!is_array($ids) || count($ids) > 100) fail('Некорректный список программ.');
            foreach ($ids as $id) {
                if (!is_int($id) || $id < 1) fail('Некорректный номер программы.');
            }
            $db->beginTransaction();
            query($db, 'SELECT id FROM users WHERE id=? FOR UPDATE', [$userId])->fetch();
            query($db, 'DELETE FROM cart_items WHERE user_id=?', [$userId]);
            foreach (array_unique($ids) as $id) {
                query($db, 'INSERT INTO cart_items(user_id,product_id) SELECT ?,id FROM products WHERE id=? AND available=1', [$userId,$id]);
            }
            $rows = cartRows($db, $userId);
            $db->commit();
            $_SESSION['cart'] = array_column($rows, 'id');
            respond(['items' => $rows]);
        case 'GET /api/admin':
            requireUser($user, true);
            $order = ['name'=>'p.name','price'=>'p.price','category'=>'c.name,p.name','recent'=>'p.id DESC'][$_GET['sort'] ?? 'recent'] ?? 'p.id DESC';
            respond([
                'programs' => query($db, 'SELECT p.*,c.name AS category FROM products p JOIN categories c ON c.id=p.category_id ORDER BY ' . $order)->fetchAll(),
                'categories' => query($db, 'SELECT id,name FROM categories ORDER BY id')->fetchAll(),
                'users' => query($db, 'SELECT id,name,email,role,created_at FROM users ORDER BY id DESC')->fetchAll(),
                'feedback' => query($db, 'SELECT id,name,email,subject,message,rating,status FROM feedback ORDER BY id DESC')->fetchAll()
            ]);
        case 'POST /api/admin/program':
        case 'PUT /api/admin/program':
            requireUser($user, true);
            $category = filter_var($data['category_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$category || !query($db, 'SELECT id FROM categories WHERE id=?', [$category])->fetchColumn()) fail('Выберите категорию.');
            $price = input($data, 'price', 1, 11);
            if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $price)) fail('Укажите цену в формате 0.00.');
            $name = input($data, 'name', 2, 120);
            $fields = [$category,$name,input($data, 'short_description', 3, 500),input($data, 'description', 3, 5000),$price,($data['available'] ?? '') === 'on' ? 1 : 0];
            if ($method === 'POST') {
                query($db, 'INSERT INTO products(category_id,name,short_description,description,price,available,manufacturer_id,alias) VALUES (?,?,?,?,?,?,1,?)',
                    [...$fields, 'program-' . bin2hex(random_bytes(8))]);
            } else {
                query($db, 'UPDATE products SET category_id=?,name=?,short_description=?,description=?,price=?,available=? WHERE id=?', [...$fields, (int) ($data['id'] ?? 0)]);
            }
            respond(['message' => 'Программа сохранена.']);
        case 'DELETE /api/admin/program':
            requireUser($user, true);
            query($db, 'DELETE FROM products WHERE id=?', [(int) ($data['id'] ?? 0)]);
            respond(['message' => 'Программа удалена.']);
        case 'PUT /api/admin/user':
            requireUser($user, true);
            $id = (int) ($data['id'] ?? 0);
            $role = $data['role'] ?? '';
            if ($id === $userId || !in_array($role, ['user','admin'], true)) fail('Выберите роль другого пользователя.');
            query($db, 'UPDATE users SET role=? WHERE id=?', [$role,$id]);
            respond(['message' => 'Роль изменена.']);
        case 'PUT /api/admin/feedback':
            requireUser($user, true);
            $status = $data['status'] ?? '';
            if (!in_array($status, ['new','in_progress','resolved'], true)) fail('Некорректный статус.');
            query($db, 'UPDATE feedback SET status=? WHERE id=?', [$status,(int) ($data['id'] ?? 0)]);
            respond(['message' => 'Статус изменён.']);
        default:
            fail('Маршрут не найден.', 404);
    }
} catch (PDOException $error) {
    if ($db->inTransaction()) $db->rollBack();
    if (($error->errorInfo[1] ?? null) === 1062) fail('Этот email уже используется.', 409);
    error_log($error->getMessage());
    fail('Ошибка базы данных. Проверьте импорт схемы.', 503);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    error_log($error->getMessage());
    fail('Ошибка сервера.', 500);
}
