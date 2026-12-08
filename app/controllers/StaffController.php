<?php
require_once __DIR__ . '/../models/Staff.php';

class StaffController
{
    public function search(PDO $pdo, string $query): array
    {
        return Staff::search($pdo, $query);
    }
}
