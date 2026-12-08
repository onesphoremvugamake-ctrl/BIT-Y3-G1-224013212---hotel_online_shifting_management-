<?php
require_once __DIR__ . '/../models/User.php';

class AuthController
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function authenticate(string $identifier, string $password): ?array
    {
        $user = User::findForLogin($this->pdo, $identifier);
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            return null;
        }

        return $user;
    }

    public function registerStaff(array $input): array
    {
        $old = [
            'full_name' => $this->submittedString($input, 'full_name'),
            'username' => $this->submittedString($input, 'username'),
            'email' => $this->submittedString($input, 'email'),
            'phone' => $this->submittedString($input, 'phone'),
            'position' => $this->submittedString($input, 'position'),
            'department' => $this->submittedString($input, 'department'),
        ];
        $password = $this->submittedString($input, 'password', false);
        $confirmPassword = $this->submittedString($input, 'confirm_password', false);
        $errors = [];

        if ($old['full_name'] === '' || strlen($old['full_name']) > 150) {
            $errors[] = 'Enter your name using up to 150 characters.';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,100}$/', $old['username'])) {
            $errors[] = 'Username must be 3–100 characters and use letters, numbers, dots, underscores, or hyphens.';
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 150) {
            $errors[] = 'Enter a valid email address of up to 150 characters.';
        }
        if ($old['phone'] !== '' && strlen($old['phone']) > 30) {
            $errors[] = 'Phone number must be 30 characters or fewer.';
        }
        if ($old['position'] === '' || strlen($old['position']) > 80) {
            $errors[] = 'Enter a job title using up to 80 characters.';
        }
        if (!in_array($old['department'], staff_departments(), true)) {
            $errors[] = 'Choose a department.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $confirmPassword) {
            $errors[] = 'The passwords do not match.';
        }

        if ($errors) {
            return ['old' => $old, 'errors' => $errors, 'created' => false];
        }

        if (User::staffCredentialsExist($this->pdo, $old['username'], $old['email'])) {
            return [
                'old' => $old,
                'errors' => ['That username or email address is already registered.'],
                'created' => false,
            ];
        }

        try {
            User::createStaffAccount($this->pdo, $old + ['password' => $password]);
        } catch (PDOException $exception) {
            error_log('Staff self-registration failed: ' . $exception->getMessage());
            return [
                'old' => $old,
                'errors' => ['Your account could not be created. Check that the username and email are unique, then try again.'],
                'created' => false,
            ];
        }

        return ['old' => $old, 'errors' => [], 'created' => true];
    }

    private function submittedString(array $input, string $field, bool $trim = true): string
    {
        $value = $input[$field] ?? '';
        if (!is_string($value)) {
            return '';
        }

        return $trim ? trim($value) : $value;
    }
}
