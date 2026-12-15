<?php 
    // navbar.php — include right after the <body> tag
?>

<nav class="navbar navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="index.php">(•⩊•) Uwu Cafe (•⩊•)</a>
        <div class="d-flex align-items-center gap-2">
            <?php if (is_admin() || is_staff()): ?>
                <a href="loans.php" class="btn btn-outline-light btn-sm">Loans</a>
                <a href="orders.php" class="btn btn-outline-light btn-sm">Orders</a>
                <a href="users.php" class="btn btn-outline-light btn-sm">Users</a>
                <a href="cards.php" class="btn btn-outline-light btn-sm">Cards</a>
            <?php endif; ?>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="my_loans.php" class="btn btn-outline-light btn-sm">My Loans</a>
            <?php endif; ?>
            <?php if (is_customer() || is_staff()): ?>
                <a href="history.php" class="btn btn-outline-light btn-sm">History</a>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['user_id'])): ?>
                <span class="text-white small">
                    <?= htmlspecialchars($_SESSION['username']) ?>
                    <span class="badge <?= role_badge_class($_SESSION['role']) ?>">
                        <?= htmlspecialchars($_SESSION['role']) ?>
                    </span>
                </span>
                <form method="post" action="logout.php" class="d-inline">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm">Logout</button>
                </form>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline-light btn-sm">Login</a>
                <a href="register.php" class="btn btn-light btn-sm">Register</a>
            <?php endif; ?>
        </div>
    </div>
</nav>
