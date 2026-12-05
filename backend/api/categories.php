<?php
require_once __DIR__ . '/../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];
$categoryId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($input['id'] ?? 0);

$allowedTypes = ['income', 'expense'];

switch ($method) {
    case 'GET':
        $filterType = $_GET['type'] ?? '';

        if (!empty($filterType) && in_array($filterType, $allowedTypes, true)) {
            $stmt = mysqli_prepare($conn, "SELECT id, name, type, created_at FROM categories WHERE user_id = ? AND type = ? ORDER BY name ASC");
            mysqli_stmt_bind_param($stmt, "is", $userId, $filterType);
        } else {
            $stmt = mysqli_prepare($conn, "SELECT id, name, type, created_at FROM categories WHERE user_id = ? ORDER BY type ASC, name ASC");
            mysqli_stmt_bind_param($stmt, "i", $userId);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $categories = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $row['id'] = (int) $row['id'];
            $categories[] = $row;
        }

        http_response_code(200);
        echo json_encode(['status' => 'success', 'data' => $categories]);
        break;

    case 'POST':
        $name = trim($input['name'] ?? '');
        $type = trim($input['type'] ?? '');

        if (empty($name) || !in_array($type, $allowedTypes, true)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Nama kategori dan tipe (income/expense) wajib diisi']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "INSERT INTO categories (user_id, name, type) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "iss", $userId, $name, $type);

        if (mysqli_stmt_execute($stmt)) {
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Kategori berhasil ditambahkan',
                'data' => [
                    'id' => (int) mysqli_insert_id($conn),
                    'name' => $name,
                    'type' => $type
                ]
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Gagal menambah kategori']);
        }
        break;

    case 'PUT':
        if ($categoryId <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Parameter id kategori tidak valid']);
            exit;
        }

        $checkStmt = mysqli_prepare($conn, "SELECT id FROM categories WHERE id = ? AND user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($checkStmt, "ii", $categoryId, $userId);
        mysqli_stmt_execute($checkStmt);
        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Kategori tidak ditemukan']);
            exit;
        }

        $name = trim($input['name'] ?? '');
        $type = trim($input['type'] ?? '');

        if (empty($name) || !in_array($type, $allowedTypes, true)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Nama kategori dan tipe (income/expense) wajib diisi']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "UPDATE categories SET name = ?, type = ? WHERE id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, "ssii", $name, $type, $categoryId, $userId);

        if (mysqli_stmt_execute($stmt)) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Kategori berhasil diperbarui',
                'data' => [
                    'id' => $categoryId,
                    'name' => $name,
                    'type' => $type
                ]
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Gagal memperbarui kategori']);
        }
        break;

    case 'DELETE':
        if ($categoryId <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Parameter id kategori tidak valid']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "DELETE FROM categories WHERE id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $categoryId, $userId);
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) > 0) {
            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Kategori berhasil dihapus']);
        } else {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Kategori tidak ditemukan']);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan']);
        break;
}