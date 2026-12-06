
<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

function respond(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function getProduct(PDO $pdo, int $id)
{
    $stmt = $pdo->prepare(
        'SELECT * FROM products WHERE id = ?'
    );
    $stmt->execute([$id]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function validateProduct(array $data): array
{
    $errors = [];

    if (
        !isset($data['name']) ||
        !is_string($data['name']) ||
        trim($data['name']) === '' ||
        mb_strlen(trim($data['name'])) > 100
    ) {
        $errors['name'] = 'Name must be 1-100 characters';
    }

    if (
        !isset($data['price']) ||
        (!is_int($data['price']) && !is_float($data['price'])) ||
        $data['price'] < 0
    ) {
        $errors['price'] = 'Price must be a non-negative number';
    }

    if (
        array_key_exists('stock', $data) &&
        (!is_int($data['stock']) || $data['stock'] < 0)
    ) {
        $errors['stock'] = 'Stock must be a non-negative integer';
    }

    return $errors;
}

$id = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

switch ($method) {

    case 'GET':

        if (array_key_exists('id', $_GET)) {

            if ($id === false) {
                respond(404, ['error' => 'not found']);
            }

            $product = getProduct($pdo, $id);

            if (!$product) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, $product);
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM products ORDER BY id'
        );

        $stmt->execute();

        respond(200, $stmt->fetchAll(PDO::FETCH_ASSOC));

        break;

    case 'POST':

        $data = json_decode(
            file_get_contents('php://input'),
            true
        );

        $data = is_array($data) ? $data : [];

        $errors = validateProduct($data);

        if ($errors) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, price, stock)
             VALUES (?, ?, ?)'
        );

        $stmt->execute([
            trim($data['name']),
            $data['price'],
            $data['stock'] ?? 0
        ]);

        $newId = (int) $pdo->lastInsertId();

        respond(201, getProduct($pdo, $newId));

        break;

    case 'PUT':

        if ($id === false || !getProduct($pdo, $id)) {
            respond(404, ['error' => 'not found']);
        }

        $data = json_decode(
            file_get_contents('php://input'),
            true
        );

        $data = is_array($data) ? $data : [];

        $errors = validateProduct($data);

        if ($errors) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $stmt = $pdo->prepare(
            'UPDATE products
             SET name = ?, price = ?, stock = ?
             WHERE id = ?'
        );

        $stmt->execute([
            trim($data['name']),
            $data['price'],
            $data['stock'] ?? 0,
            $id
        ]);

        respond(200, getProduct($pdo, $id));

        break;

    case 'DELETE':

        if ($id === false) {
            respond(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare(
            'DELETE FROM products WHERE id = ?'
        );

        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, ['deleted' => true]);

        break;

    default:

        header('Allow: GET, POST, PUT, DELETE');
        respond(405, ['error' => 'method not allowed']);
}
