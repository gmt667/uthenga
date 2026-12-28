<?php
/**
 * The super admin and admin sign in with the email and password set in .env.
 * Only someone who can edit that file on the server can change them: no page,
 * reset link or other admin can. Empty settings leave staff sign-in as it was.
 */
final class UthengaPredefinedStaff
{
    public const MIN_LENGTH = 12;

    /** @return array<string,array{email:string,password:string,role:string,name:string}> */
    public static function all(): array
    {
        $staff = [];
        foreach (['SUPER_ADMIN' => [ROLE_SUPER_ADMIN, 'Super Admin'], 'ADMIN' => [ROLE_ADMIN, 'Admin']] as $key => [$role, $name]) {
            $email = strtolower(trim((string) uthenga_env("UTHENGA_{$key}_EMAIL", '')));
            $password = (string) uthenga_env("UTHENGA_{$key}_PASSWORD", '');
            if ($email === '' && $password === '') continue;
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < self::MIN_LENGTH || isset($staff[$email])) {
                error_log("[Uthenga auth] UTHENGA_{$key}_EMAIL and UTHENGA_{$key}_PASSWORD are ignored: use a real email of its own and at least " . self::MIN_LENGTH . ' characters.');
                continue;
            }
            $staff[$email] = ['email' => $email, 'password' => $password, 'role' => $role, 'name' => $name];
        }
        return $staff;
    }

    public static function has(string $email): bool { return isset(self::all()[strtolower(trim($email))]); }

    /** The account, when this is a predefined person with the right password. Null means refuse. */
    public static function signIn(string $email, string $password): ?array
    {
        $person = self::all()[strtolower(trim($email))] ?? null;
        if (!$person || !hash_equals(hash('sha256', $person['password']), hash('sha256', $password))) return null;
        $user = dbQueryOne('SELECT * FROM users WHERE email = ?', [$person['email']]);
        if (!$user) {
            dbExecute('INSERT INTO users (id, name, email, password_hash, role, is_approved, email_verified_at, joined_date) VALUES (?, ?, ?, ?, ?, 1, NOW(), CURDATE())',
                ['u-' . bin2hex(random_bytes(6)), $person['name'], $person['email'], password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $person['role']]);
        } elseif ($user['role'] !== $person['role']) {
            // Never turn a customer or business into staff, or change someone's rank, by signing in.
            error_log('[Uthenga auth] A predefined staff email already belongs to an account with another role.');
            return null;
        } elseif (!password_verify($password, (string) $user['password_hash'])) {
            // The password in .env has changed: everyone who used the old one is signed out.
            dbExecute('UPDATE users SET password_hash = ?, must_change_pw = 0 WHERE id = ?', [password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]), $user['id']]);
            if (uthenga_table_exists('device_sessions')) dbExecute('DELETE FROM device_sessions WHERE user_id = ?', [$user['id']]);
        } elseif (!empty($user['must_change_pw'])) dbExecute('UPDATE users SET must_change_pw = 0 WHERE id = ?', [$user['id']]);
        return dbQueryOne('SELECT * FROM users WHERE email = ?', [$person['email']]);
    }

    /** The starter accounts in setup.sql have password hashes anyone can read on GitHub. Once real staff are set, those stop working. */
    public static function isStarterHash(string $hash): bool
    {
        return self::all() !== [] && in_array($hash, ['$2y$12$FwtOazj5jswV9L4CT8c..OByb4i3V3qeHkt2.u6dgNeJBCOUcxvoe', '$2y$12$zuC8o8M.cs/xu/6qGaoai.DjVb2h90fo7zHcSDCvE.xzuwwkamaNi'], true);
    }
}
