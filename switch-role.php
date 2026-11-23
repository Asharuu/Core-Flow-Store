<?php
require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$role = trim($_GET['role'] ?? 'Admin');
$redirect = $_GET['redirect'] ?? 'index.php';

$redirect = preg_replace('/([?&])role_status=[^&]*(&|$)/', '$1', $redirect);
$redirect = preg_replace('/([?&])role_name=[^&]*(&|$)/', '$1', $redirect);
$redirect = preg_replace('/([?&])role_err=[^&]*(&|$)/', '$1', $redirect);
$redirect = rtrim($redirect, '?&');
if ($redirect === '') {
    $redirect = 'index.php';
}

$roleMapping = [
    'Admin'           => ['iduser' => 1, 'username' => 'admin_utama',      'idrole' => 1, 'role_name' => 'Admin'],
    'Staff Pengadaan' => ['iduser' => 2, 'username' => 'ashar_pengadaan',  'idrole' => 2, 'role_name' => 'Staff Pengadaan'],
    'Staff Gudang'    => ['iduser' => 3, 'username' => 'altaf_gudang',     'idrole' => 3, 'role_name' => 'Staff Gudang'],
    'Kasir'           => ['iduser' => 4, 'username' => 'rahel_kasir',      'idrole' => 4, 'role_name' => 'Kasir'],
    'Supervisor'      => ['iduser' => 5, 'username' => 'hikam_supervisor', 'idrole' => 5, 'role_name' => 'Supervisor'],
];

if (isset($roleMapping[$role])) {
    $_SESSION['user'] = $roleMapping[$role];
    $_SESSION['role'] = $role;
} else {
    try {
        $stmtRole = $pdo->prepare("SELECT id AS idrole, nama AS nama_role FROM v_role WHERE nama = ?");
        $stmtRole->execute([$role]);
        $roleData = $stmtRole->fetch();

        if ($roleData) {
            $stmtUser = $pdo->prepare("SELECT id AS iduser, `nama user` AS username, `id role` AS idrole FROM v_user WHERE `id role` = ? ORDER BY id ASC LIMIT 1");
            $stmtUser->execute([$roleData['idrole']]);
            $userData = $stmtUser->fetch();

            if (!$userData) {
                $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $roleData['nama_role']));
                $username = trim($username, '_') ?: 'user_role';
                $password = $username . '123';
                $stmtInsert = $pdo->prepare("INSERT INTO user (username, password, idrole) VALUES (?, ?, ?)");
                $stmtInsert->execute([$username, $password, $roleData['idrole']]);
                $iduser = (int)$pdo->lastInsertId();
                $userData = [
                    'iduser'   => $iduser,
                    'username' => $username,
                    'idrole'   => $roleData['idrole']
                ];
            }

            $_SESSION['user'] = [
                'iduser'    => $userData['iduser'],
                'username'  => $userData['username'],
                'idrole'    => $userData['idrole'],
                'role_name' => $roleData['nama_role']
            ];
            $_SESSION['role'] = $roleData['nama_role'];
        }
    } catch (Exception $e) {
    }
}

header('Location: ' . $redirect);
exit;
