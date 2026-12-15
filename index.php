<?php 
    // index.php 
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php'; 
    csrf_check(); // Check CSRF token

    $query_items = "SELECT i.id, i.status, i.location, p.title
              FROM item i
              LEFT JOIN publication p ON i.publication_id = p.id
              ORDER BY p.title, i.id";
    $result = mysqli_query($conn, $query_items);
?>

<!DOCTYPE html> 
<html lang="en"> 

    <head> 
        <?php include 'head.php'; ?>
        <title>Catalogue</title> 
    </head> 
 
<body class="bg-light"> 
    <?php include 'navbar.php'; ?> 
    <div class="container mt-5"> 
        <?php flash_show(); ?>
        <div class="card shadow-sm"> 
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0">Catalogue</h4>
            </div>
    
            <div class="card-body"> 
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center">No.</th>
                                <th>Title</th>
                                <th>Location</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php $no = 1; while ($row = mysqli_fetch_assoc($result)): ?>
                                <tr>
                                    <td class="text-center"><?= $no++ ?></td>
                                    <td><?= htmlspecialchars($row['title'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($row['location'] ?? '') ?></td>
                                    <td><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $row['status']))) ?></td>
                                </tr>
                            <?php endwhile; ?>

                            <?php if ($no === 1): ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">No items yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div> 
            </div> 
        </div> 
    </div> 
 
    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script> 
</body> 
 
</html>
