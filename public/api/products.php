<?php
declare(strict_types=1);

require __DIR__ . '/../../src/db.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $code, $data)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function shape(array $r): array
{
    $r['id'] = (int) $r['id'];
    $r['price'] = (float) $r['price'];
    $r['stock'] = (int) $r['stock'];
    return $r;
}

function findProduct(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM products WHERE id = :id');
    $st->execute([':id' => $id]);
    $row = $st->fetch();
    return $row ? shape($row) : null;
}

/** Returns [cleanValues, errors]. */
function validate($body): array
{
    $errors = [];
    if (!is_array($body)) {
        return [[], ['body' => 'invalid JSON']];
    }

    $name = $body['name'] ?? null;
    if (!is_string($name) || mb_strlen(trim($name)) < 1 || mb_strlen($name) > 100) {
        $errors['name'] = 'required, 1-100 characters';
    }

    $price = $body['price'] ?? null;
    if (!(is_int($price) || is_float($price)) || $price < 0) {
        $errors['price'] = 'required, number >= 0';
    }

    $stock = $body['stock'] ?? 0;
    if (!is_int($stock) || $stock < 0) {
        $errors['stock'] = 'integer >= 0';
    }

    return [['name' => $name, 'price' => $price, 'stock' => $stock], $errors];
}

// Parse ?id= strictly (digits only) so injection strings never reach SQL.
$id = null;
if (isset($_GET['id'])) {
    $raw = $_GET['id'];
    if (!is_string($raw) || !ctype_digit($raw)) {
        respond(404, ['error' => 'not found']);
    }
    $id = (int) $raw;
}

$method = $_SERVER['REQUEST_METHOD'];

try {
    $pdo = db();

    switch ($method) {
        case 'GET':
            if ($id === null) {
                $rows = $pdo->query('SELECT * FROM products ORDER BY id')->fetchAll();
                respond(200, array_map('shape', $rows));
            }
            $p = findProduct($pdo, $id);
            $p ? respond(200, $p) : respond(404, ['error' => 'not found']);

        case 'POST':
            [$v, $errors] = validate(json_decode(file_get_contents('php://input'), true));
            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }
            $st = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
            $st->execute([':name' => $v['name'], ':price' => $v['price'], ':stock' => $v['stock']]);
            respond(201, findProduct($pdo, (int) $pdo->lastInsertId()));

        case 'PUT':
            if ($id === null || findProduct($pdo, $id) === null) {
                respond(404, ['error' => 'not found']);
            }
            [$v, $errors] = validate(json_decode(file_get_contents('php://input'), true));
            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }
            $st = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
            $st->execute([':name' => $v['name'], ':price' => $v['price'], ':stock' => $v['stock'], ':id' => $id]);
            respond(200, findProduct($pdo, $id));

        case 'DELETE':
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }
            $st = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $st->execute([':id' => $id]);
            $st->rowCount() > 0 ? respond(200, ['deleted' => true]) : respond(404, ['error' => 'not found']);

        default:
            respond(405, ['error' => 'method not allowed']);
    }
} catch (Throwable $e) {
    respond(500, ['error' => 'server error']);
}