<?php
session_start();
include '../includes/db_connect.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== TRUE) {
    header("Location: index.php"); 
    exit();
}

$db_name = "grocery_db"; 
$action_message = '';
$table_list = [];

$sql_tables = "SHOW TABLES";
$result_tables = $conn->query($sql_tables);
if ($result_tables) {
    while ($row = $result_tables->fetch_array()) {
        $table_list[] = $row[0];
    }
}


if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    
    if ($_POST['action'] == 'create_index' && !empty($_POST['table_name']) && !empty($_POST['column_name'])) {
        $table = $conn->real_escape_string($_POST['table_name']);
        $column = $conn->real_escape_string($_POST['column_name']);
        $index_name = "idx_" . $table . "_" . $column;
        
        $create_sql = "CREATE INDEX $index_name ON $table ($column)";
        
        if ($conn->query($create_sql) === TRUE) {
            $action_message = "✔️ Index '$index_name' has been created successfully.";
        } else {
            $action_message = "❌ Error: Failed to create index. " . $conn->error;
        }

    } elseif ($_POST['action'] == 'drop_index' && !empty($_POST['table_name']) && !empty($_POST['index_name'])) {
        $table = $conn->real_escape_string($_POST['table_name']);
        $index_name = $conn->real_escape_string($_POST['index_name']);
        
        if (substr($index_name, 0, 3) == 'PRI' || substr($index_name, 0, 2) == 'FK') {
            $action_message = "❌ Error: Primary Key or Foreign Key indexes cannot be dropped.";
        } else {
            $drop_sql = "DROP INDEX $index_name ON $table";
            if ($conn->query($drop_sql) === TRUE) {
                $action_message = "✅ Index '$index_name' has been removed successfully.";
            } else {
                $action_message = "❌ Error: Error removing index: " . $conn->error;
            }
        }
    }
}

// ---------------------------------------------------
// B) All Indexes Fetch
// ---------------------------------------------------
$all_indexes = [];
foreach ($table_list as $table) {
    $sql_indexes = "SHOW INDEX FROM `$table`";
    $result_indexes = $conn->query($sql_indexes);
    if ($result_indexes) {
        while ($row = $result_indexes->fetch_assoc()) {
            $key_type = 'USER_DEFINED';
            $lock_option = 'DROP';

            if ($row['Key_name'] === 'PRIMARY') {
                $key_type = 'PRIMARY KEY';
                $lock_option = 'LOCKED';
            } elseif (substr($row['Key_name'], 0, 3) === 'fk_') { 
                $key_type = 'FOREIGN KEY';
                $lock_option = 'LOCKED';
            } elseif ($row['Non_unique'] == 0 && $row['Key_name'] != 'PRIMARY') {
                 $key_type = 'UNIQUE INDEX';
                 $lock_option = 'DROP'; 
            }
            
            $all_indexes[] = [
                'Table' => $row['Table'],
                'Index_Name' => $row['Key_name'],
                'Column_Name' => $row['Column_name'],
                'Type' => $key_type,
                'Lock' => $lock_option
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Index Management - Admin Panel</title>
    <link rel="stylesheet" href="../assets/css/style.css"> 
    <script>
        function getColumns(tableName) {
            console.log("Fetching columns for: " + tableName);
            document.getElementById('column_dropdown').innerHTML = '<option value="">-- AJAX Implementation Required --</option>';
                    }
    </script>
</head>
<body class="admin-dashboard-body">

<header class="main-header">
    <div class="logo">
        <h1>Index Manager</h1>
    </div>
    <nav class="nav-menu">
        <a href="dashboard.php">← Dashboard</a>
        <a href="logout.php" style="background-color: #d9534f;">Logout</a>
    </nav>
</header>

<main style="padding: 20px 5%;">
    <h2>Index Management Tool</h2>
    
    <?php if ($action_message): ?>
        <p class="message <?php echo strpos($action_message, '✅') !== false ? 'success' : 'error'; ?>"><?php echo $action_message; ?></p>
    <?php endif; ?>

    <div class="product-management-section" style="max-width: 600px; margin-bottom: 40px;">
        <h3>Create New Index</h3>
        <form method="POST" action="index_manager.php" class="product-form">
            <input type="hidden" name="action" value="create_index">

            <label>Select Table:</label>
            <select name="table_name" onchange="getColumns(this.value)" required>
                <option value="">Select a Table</option>
                <?php foreach ($table_list as $table): ?>
                    <option value="<?php echo htmlspecialchars($table); ?>"><?php echo htmlspecialchars($table); ?></option>
                <?php endforeach; ?>
            </select>

            <label>Column Name:</label>
            <input type="text" name="column_name" placeholder="Enter Column Name (e.g., email)" required>

            <button type="submit">Create Index</button>
        </form>
    </div>

    <div class="product-management-section">
        <h3>Existing Indexes (Database: <?php echo htmlspecialchars($db_name); ?>)</h3>
        <table class="product-list-table">
            <thead>
                <tr>
                    <th>Table</th>
                    <th>Index Name</th>
                    <th>Column Name</th>
                    <th>Type</th>
                    <th>Lock Option</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!empty($all_indexes)): ?>
                <?php foreach ($all_indexes as $index): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($index['Table']); ?></td>
                        <td><?php echo htmlspecialchars($index['Index_Name']); ?></td>
                        <td><?php echo htmlspecialchars($index['Column_Name']); ?></td>
                        <td>
                            <strong style="color: <?php echo ($index['Type'] == 'PRIMARY KEY' ? 'red' : ($index['Type'] == 'FOREIGN KEY' ? 'blue' : 'green')); ?>;">
                                <?php echo $index['Type']; ?>
                            </strong>
                        </td>
                        <td>
                            <?php if ($index['Lock'] == 'LOCKED'): ?>
                                <span style="color: red; font-weight: bold;">🔒 LOCKED</span>
                            <?php else: ?>
                                <form method="POST" action="index_manager.php" style="display:inline;" 
                                    onsubmit="return confirm('Are you sure you want to remove the index: <?php echo $index['Index_Name']; ?>?');">
                                    <input type="hidden" name="action" value="drop_index">
                                    <input type="hidden" name="table_name" value="<?php echo htmlspecialchars($index['Table']); ?>">
                                    <input type="hidden" name="index_name" value="<?php echo htmlspecialchars($index['Index_Name']); ?>">
                                    <button type="submit" class="delete-button">DROP</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="5">No indexes are currently available.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>

<?php include '../includes/footer.php'; ?>
<?php $conn->close(); ?>