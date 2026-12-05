<?php
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan, gunakan POST']);
    exit;
}

$input = json_decode(file_get_contents("php://input"), true) ?? [];
$action = $_GET['action'] ?? ($input['action'] ?? '');

switch ($action) {
    case 'register':
        $name = trim($input['name'] ?? '');
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        if (empty($name) || empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Nama, email, dan password wajib diisi']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Format email tidak valid']);
            exit;
        }

        if (strlen($password) < 6) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Password minimal 6 karakter']);
            exit;
        }

        // Cek apakah email sudah terdaftar
        $checkStmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($checkStmt, "s", $email);
        mysqli_stmt_execute($checkStmt);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))) {
            http_response_code(409);
            echo json_encode(['status' => 'error', 'message' => 'Email sudah terdaftar']);
            exit;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $insertStmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($insertStmt, "sss", $name, $email, $passwordHash);

        if (mysqli_stmt_execute($insertStmt)) {
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Registrasi berhasil',
                'data' => [
                    'id' => mysqli_insert_id($conn),
                    'name' => $name,
                    'email' => $email
                ]
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan akun']);
        }
        break;

    case 'login':
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        if (empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Email dan password wajib diisi']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "SELECT id, name, email, password_hash FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$user || !password_verify($password, $user['password_hash'])) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Email atau password salah']);
            exit;
        }

        $token = bin2hex(random_bytes(32));
        $updateStmt = mysqli_prepare($conn, "UPDATE users SET api_token = ? WHERE id = ?");
        mysqli_stmt_bind_param($updateStmt, "si", $token, $user['id']);
        mysqli_stmt_execute($updateStmt);

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'message' => 'Login berhasil',
            'token' => $token,
            'user' => [
                'id' => (int) $user['id'],
                'name' => $user['name'],
                'email' => $user['email']
            ]
        ]);
        break;

    case 'logout':
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $authHeader = $headers['Authorization'] ?? ($headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));

        if (preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            $token = $matches[1];
            $stmt = mysqli_prepare($conn, "UPDATE users SET api_token = NULL WHERE api_token = ?");
            mysqli_stmt_bind_param($stmt, "s", $token);
            mysqli_stmt_execute($stmt);
        }

        http_response_code(200);
        echo json_encode(['status' => 'success', 'message' => 'Logout berhasil']);
        break;

    default:
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Parameter action tidak valid (gunakan register, login, atau logout)']);
        break;
}