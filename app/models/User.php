<?php
class User {
    public $user_id;
    public $username;
    public $email;
    public $role;
    public $created_at;

    public static function findForLogin(PDO $pdo, string $identifier): ?array
    {
        $statement = $pdo->prepare(
            'SELECT u.user_id, u.username, u.email, u.password_hash, u.role,
                    s.staff_id, s.full_name, s.profile_image
             FROM users u LEFT JOIN staff s ON s.user_id = u.user_id
             WHERE u.username = :username OR u.email = :email
             LIMIT 1'
        );
        $statement->execute(['username' => $identifier, 'email' => $identifier]);
        $user = $statement->fetch();

        return $user ?: null;
    }

    public static function staffCredentialsExist(PDO $pdo, string $username, string $email): bool
    {
        $statement = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM users WHERE username = :username OR email = :user_email) +
                (SELECT COUNT(*) FROM staff WHERE email = :staff_email)'
        );
        $statement->execute([
            'username' => $username,
            'user_email' => $email,
            'staff_email' => $email,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    public static function createStaffAccount(PDO $pdo, array $data): void
    {
        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'INSERT INTO users (username, email, password_hash, role)
                 VALUES (:username, :email, :password_hash, :role)'
            );
            $statement->execute([
                'username' => $data['username'],
                'email' => $data['email'],
                'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
                'role' => 'staff',
            ]);
            $userId = (int) $pdo->lastInsertId();

            $statement = $pdo->prepare(
                'INSERT INTO staff (user_id, full_name, role, department, phone, email)
                 VALUES (:user_id, :full_name, :role, :department, :phone, :email)'
            );
            $statement->execute([
                'user_id' => $userId,
                'full_name' => $data['full_name'],
                'role' => $data['position'],
                'department' => $data['department'],
                'phone' => $data['phone'] !== '' ? $data['phone'] : null,
                'email' => $data['email'],
            ]);
            $pdo->commit();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
