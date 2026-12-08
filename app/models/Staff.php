<?php
class Staff {
    public $staff_id;
    public $full_name;
    public $role;
    public $phone;
    public $email;

    public static function search(PDO $pdo, string $query): array
    {
        $search = '%' . $query . '%';
        $statement = $pdo->prepare(
            'SELECT st.staff_id, st.full_name, st.role, st.email
             FROM staff st
             LEFT JOIN users u ON u.user_id = st.user_id
             WHERE (u.user_id IS NULL OR u.role = \'staff\')
               AND (st.full_name LIKE :name_query OR st.role LIKE :role_query OR st.email LIKE :email_query)
             ORDER BY st.full_name
             LIMIT 10'
        );
        $statement->execute([
            'name_query' => $search,
            'role_query' => $search,
            'email_query' => $search,
        ]);

        return $statement->fetchAll();
    }
}
