<?php
    // delete.php
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_staff_or_admin();
    csrf_check();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $type = $_POST['type'] ?? 'publication';
        $id = (int)($_POST['id'] ?? 0);
        $publicationId = (int)($_POST['publication_id'] ?? 0);

        if ($id > 0 && $type === 'item') {
            $stmt = $conn->prepare("DELETE FROM item WHERE id = ?");
            $stmt->bind_param('i', $id);
            try {
                $stmt->execute();
                flash_set('success', 'Copy deleted.');
            } catch (mysqli_sql_exception $e) {
                flash_set('danger', 'This copy has existing loan or reservation history and cannot be deleted. Change its status to Withdrawn instead.');
            }
            $stmt->close();

            header("Location: " . ($publicationId > 0 ? "edit.php?id=" . $publicationId : "index.php"));
            exit;
        }

        if ($id > 0 && $type === 'publication') {
            $stmt = $conn->prepare("DELETE FROM publication WHERE id = ?");
            $stmt->bind_param('i', $id);
            try {
                $stmt->execute();
                flash_set('success', 'Publication deleted.');
                header("Location: index.php");
                exit;
            } catch (mysqli_sql_exception $e) {
                flash_set('danger', 'Cannot delete publication while it still has items, loans, or reservations attached.');
                header("Location: edit.php?id=" . $id);
                exit;
            }
        }
    }

    header("Location: index.php");
    exit;
