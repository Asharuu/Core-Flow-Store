<?php
require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $namaRole = trim($_POST['nama_role'] ?? '');
    $redirect = $_POST['redirect'] ?? 'index.php';

    $redirect = preg_replace('/([?&])role_status=[^&]*(&|$)/', '$1', $redirect);
    $redirect = preg_replace('/([?&])role_name=[^&]*(&|$)/', '$1', $redirect);
    $redirect = preg_replace('/([?&])role_err=[^&]*(&|$)/', '$1', $redirect);
    $redirect = rtrim($redirect, '?&');
    $sep = (strpos($redirect, '?') !== false) ? '&' : '?';

    if ($namaRole !== '') {
        try {
            $stmtCek = $pdo->prepare("SELECT id AS idrole, nama AS nama_role FROM v_role WHERE LOWER(nama) = LOWER(?)");
            $stmtCek->execute([$namaRole]);
            $existing = $stmtCek->fetch();

            if ($existing) {
                header("Location: {$redirect}{$sep}role_status=exists&role_name=" . urlencode($namaRole));
                exit;
            }

            $stmt = $pdo->prepare("INSERT INTO role (nama_role) VALUES (?)");
            $stmt->execute([$namaRole]);
            $idrole = (int)$pdo->lastInsertId();

            $baseUser = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $namaRole));
            $baseUser = trim($baseUser, '_');
            if ($baseUser === '') {
                $baseUser = 'role_' . $idrole;
            }

            $username = $baseUser;
            $stmtUserCek = $pdo->prepare("SELECT id AS iduser FROM v_user WHERE `nama user` = ?");
            $stmtUserCek->execute([$username]);
            if ($stmtUserCek->fetch()) {
                $username = $baseUser . '_' . $idrole;
            }
            $password = $username . '123';

            $stmtUser = $pdo->prepare("INSERT INTO user (username, password, idrole) VALUES (?, ?, ?)");
            $stmtUser->execute([$username, $password, $idrole]);
            $iduser = (int)$pdo->lastInsertId();

            $_SESSION['user'] = [
                'iduser'    => $iduser,
                'username'  => $username,
                'idrole'    => $idrole,
                'role_name' => $namaRole
            ];
            $_SESSION['role'] = $namaRole;

            header("Location: {$redirect}{$sep}role_status=success&role_name=" . urlencode($namaRole));
            exit;
        } catch (Exception $e) {
            header("Location: {$redirect}{$sep}role_status=error&role_err=" . urlencode($e->getMessage()));
            exit;
        }
    }
}

header('Location: index.php');
exit;
