<?php
$query = ['label' => '1'];
$rawIds = $_GET['ids'] ?? (isset($_GET['id']) ? [$_GET['id']] : []);
if (!is_array($rawIds)) {
    $rawIds = [$rawIds];
}
$ids = [];
foreach ($rawIds as $value) {
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($id !== false && $id > 0) {
        $ids[] = $id;
    }
}
if ($ids) {
    $query['ids'] = array_values(array_unique($ids));
}
$quantity = filter_var($_GET['quantity'] ?? null, FILTER_VALIDATE_INT);
if ($quantity !== false && $quantity !== null && $quantity >= 1 && $quantity <= 100) {
    $query['quantity'] = $quantity;
}
header('Location: alat.php?' . http_build_query($query));
exit;
