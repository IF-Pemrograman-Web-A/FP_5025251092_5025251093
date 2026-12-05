<?php
require_once __DIR__ . '/../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];
$walletId = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($input['id'] ?? 0);

$allowedTypes = ['tunai', 'bank', 'e-wallet'];

switch ($method) {
    case 'GET':
        if ($walletId > 0) {
            $stmt = mysqli_prepare($conn, "SELECT id, name, type, balance, created_at FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, "ii", $walletId, $userId);
            mysqli_stmt_execute($stmt);
            $wallet = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if (!$wallet) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Dompet tidak ditemukan']);
                exit;
            }

            $wallet['id'] = (int) $wallet['id'];
            $wallet['balance'] = (float) $wallet['balance'];

            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $wallet]);
        } else {
            $stmt = mysqli_prepare($conn, "SELECT id, name, type, balance, created_at FROM wallets WHERE user_id = ? ORDER BY id ASC");
            mysqli_stmt_bind_param($stmt, "i", $userId);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            $wallets = [];
            while ($row = mysqli_fetch_assoc($result)) {
                $row['id'] = (int) $row['id'];
                $row['balance'] = (float) $row['balance'];
                $wallets[] = $row;
            }

            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $wallets]);
        }
        break;

    case 'POST':
        $name = trim($input['name'] ?? '');
        $type = trim($input['type'] ?? 'tunai');
        $balance = isset($input['balance']) ? (float) $input['balance'] : 0.0;

        if (empty($name)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Nama dompet wajib diisi']);
            exit;
        }

        if (!in_array($type, $allowedTypes, true)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Tipe dompet harus tunai, bank, atau e-wallet']);
            exit;
        }

        if ($balance < 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Saldo awal tidak boleh negatif']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "INSERT INTO wallets (user_id, name, type, balance) VALUES (?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "issd", $userId, $name, $type, $balance);

        if (mysqli_stmt_execute($stmt)) {
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Dompet berhasil ditambahkan',
                'data' => [
                    'id' => (int) mysqli_insert_id($conn),
                    'name' => $name,
                    'type' => $type,
                    'balance' => $balance
                ]
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Gagal menambah dompet']);
        }
        break;

    case 'PUT':
        if ($walletId <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Parameter id dompet tidak valid']);
            exit;
        }

        // Pastikan dompet ada dan milik user yang sedang login
        $checkStmt = mysqli_prepare($conn, "SELECT id FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($checkStmt, "ii", $walletId, $userId);
        mysqli_stmt_execute($checkStmt);
        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Dompet tidak ditemukan']);
            exit;
        }

        $name = trim($input['name'] ?? '');
        $type = trim($input['type'] ?? '');
        $balance = isset($input['balance']) ? (float) $input['balance'] : null;

        if (empty($name) || !in_array($type, $allowedTypes, true) || $balance === null) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Nama, tipe dompet, dan saldo wajib diisi dengan benar']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "UPDATE wallets SET name = ?, type = ?, balance = ? WHERE id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, "ssdii", $name, $type, $balance, $walletId, $userId);

        if (mysqli_stmt_execute($stmt)) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Dompet berhasil diperbarui',
                'data' => [
                    'id' => $walletId,
                    'name' => $name,
                    'type' => $type,
                    'balance' => $balance
                ]
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Gagal memperbarui dompet']);
        }
        break;

    case 'DELETE':
        if ($walletId <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Parameter id dompet tidak valid']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "DELETE FROM wallets WHERE id = ? AND user_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $walletId, $userId);
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) > 0) {
            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Dompet berhasil dihapus']);
        } else {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Dompet tidak ditemukan']);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan']);
        break;
}