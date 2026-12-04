<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

// Send JSON response
function respond($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Read JSON body
function getJsonInput(): array
{
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (!is_array($data)) {
        respond([
            'error' => 'validation',
            'fields' => ['json' => 'Invalid JSON body']
        ], 422);
    }

    return $data;
}

// Validate product information
function validateProduct(array $data): array
{
    $errors = [];

    // Validate name
    if (!isset($data['name']) || !is_string($data['name'])) {
        $errors['name'] = 'Name is required';
    } else {
        $name = trim($data['name']);

        if ($name === '') {
            $errors['name'] = 'Name is required';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Name must not exceed 100 characters';
        }
    }

    // Validate price
    if (!isset($data['price']) ||
        !is_numeric($data['price']) ||
        !is_finite((float) $data['price']) ||
        (float) $data['price'] < 0) {
        $errors['price'] = 'Price must be a number greater than or equal to 0';
    }

    // Validate stock
    $stock = $data['stock'] ?? 0;

    if (filter_var($stock, FILTER_VALIDATE_INT) === false || $stock < 0) {
        $errors['stock'] = 'Stock must be a non-negative integer';
    }

    return $errors;
}

try {
    // GET: List all products or get one product
    if ($method === 'GET') {

        if (isset($_GET['id'])) {
            $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);

            if ($id === false || $id < 1) {
                respond(['error' => 'not found'], 404);
            }

            $stmt = $pdo->prepare(
                "SELECT * FROM products WHERE id = ?"
            );
            $stmt->execute([$id]);

            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                respond(['error' => 'not found'], 404);
            }

            respond($product);
        }

        $stmt = $pdo->prepare("SELECT * FROM products");
        $stmt->execute();

        respond($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    // POST: Create a product
    elseif ($method === 'POST') {

        $data = getJsonInput();
        $errors = validateProduct($data);

        if (!empty($errors)) {
            respond([
                'error' => 'validation',
                'fields' => $errors
            ], 422);
        }

        $name = trim($data['name']);
        $price = (float) $data['price'];
        $stock = (int) ($data['stock'] ?? 0);

        $stmt = $pdo->prepare(
            "INSERT INTO products (name, price, stock)
             VALUES (?, ?, ?)"
        );

        $stmt->execute([$name, $price, $stock]);

        $id = $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            "SELECT * FROM products WHERE id = ?"
        );
        $stmt->execute([$id]);

        respond($stmt->fetch(PDO::FETCH_ASSOC), 201);
    }

    // PUT: Update a product
    elseif ($method === 'PUT') {

        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

        if ($id === false || $id === null || $id < 1) {
            respond(['error' => 'not found'], 404);
        }

        $stmt = $pdo->prepare(
            "SELECT * FROM products WHERE id = ?"
        );
        $stmt->execute([$id]);

        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            respond(['error' => 'not found'], 404);
        }

        $data = getJsonInput();
        $errors = validateProduct($data);

        if (!empty($errors)) {
            respond([
                'error' => 'validation',
                'fields' => $errors
            ], 422);
        }

        $name = trim($data['name']);
        $price = (float) $data['price'];
        $stock = (int) ($data['stock'] ?? 0);

        $stmt = $pdo->prepare(
            "UPDATE products
             SET name = ?, price = ?, stock = ?
             WHERE id = ?"
        );

        $stmt->execute([$name, $price, $stock, $id]);

        $stmt = $pdo->prepare(
            "SELECT * FROM products WHERE id = ?"
        );
        $stmt->execute([$id]);

        respond($stmt->fetch(PDO::FETCH_ASSOC));
    }

    // DELETE: Delete a product
    elseif ($method === 'DELETE') {

        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

        if ($id === false || $id === null || $id < 1) {
            respond(['error' => 'not found'], 404);
        }

        $stmt = $pdo->prepare(
            "DELETE FROM products WHERE id = ?"
        );

        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            respond(['error' => 'not found'], 404);
        }

        respond(['deleted' => true]);
    }

    // Unsupported method
    else {
        respond(['error' => 'method not allowed'], 405);
    }

} catch (PDOException $e) {
    respond(['error' => 'database error'], 500);
}
